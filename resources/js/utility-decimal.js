export function scaledDecimal(value, places, signed = false) {
    const text = String(value ?? '').trim();
    if (!new RegExp(`^${signed ? '-?' : ''}\\d+(?:\\.\\d{1,${places}})?$`).test(text)) return null;
    const negative = text.startsWith('-');
    const [whole, fraction = ''] = text.replace(/^-/, '').split('.');
    const amount = BigInt(whole) * 10n ** BigInt(places) + BigInt(fraction.padEnd(places, '0'));
    return negative ? -amount : amount;
}

export function formatDecimal(value, places) {
    const sign = value < 0n ? '-' : '';
    if (value < 0n) value = -value;
    const scale = 10n ** BigInt(places);
    return `${sign}${value / scale}.${String(value % scale).padStart(places, '0')}`;
}

/** RM text for an amount in sen; a credit is shown in brackets, like App\Support\Money: -1100 => "RM (11.00)". */
export function formatMoney(cents) {
    const text = new Intl.NumberFormat('en-MY', { style: 'currency', currency: 'MYR' }).format(Math.abs(cents) / 100);
    return cents < 0 ? text.replace(/[\d,.]+/, number => `(${number})`) : text;
}

const roundedCents = nano => nano < 0n ? -((-nano + 5000000n) / 10000000n) : (nano + 5000000n) / 10000000n;

export function tariffCalculation(profile, usage, billAmount = null) {
    // Negative usage is priced like the same positive usage, then turned into a credit (same rule as UtilityCalculationService).
    const signedUsage = usage === null || usage === '' ? null : scaledDecimal(usage, 3, true);
    const usageBilled = !['fixed', 'actual_bill'].includes(profile.calculation);
    const credit = usageBilled && signedUsage !== null && signedUsage < 0n, sign = credit ? -1n : 1n;
    const used = signedUsage === null ? null : signedUsage * (signedUsage < 0n ? -1n : 1n);
    const method = profile.calculation;
    let total = 0n;
    const blocks = [];
    if (method === 'fixed' || method === 'actual_bill') {
        const cents = scaledDecimal(method === 'fixed' ? profile.fixed_amount : billAmount, 2);
        if (cents === null) return null;
        total = cents * 10000000n;
    } else {
        if (used === null || !['blocks', 'flat', 'whole_usage'].includes(method)) return null;
        const tiers = profile.tiers;
        if (!Array.isArray(tiers) || !tiers.length || (method === 'flat' && tiers.length !== 1)) return null;
        let lower = 0n;
        for (let index = 0; index < tiers.length; index++) {
            const tier = tiers[index], unlimited = tier.limit === null || tier.limit === '';
            const upper = unlimited ? null : scaledDecimal(tier.limit, 3), rate = scaledDecimal(tier.rate, 6);
            if (rate === null || (!unlimited && (upper === null || upper <= lower)) || (index === tiers.length - 1 ? !unlimited : unlimited)) return null;
            let quantity = method === 'blocks' ? (upper === null || used < upper ? used : upper) - lower : (upper === null || used <= upper ? used : 0n);
            if (quantity < 0n) quantity = 0n;
            const raw = quantity * rate;
            total += raw;
            if (quantity > 0n) blocks.push({ quantity: formatDecimal(sign * quantity, 3), rate: formatDecimal(rate, 6), amount: Number(roundedCents(sign * raw)) });
            if (method !== 'blocks' && (upper === null || used <= upper)) break;
            if (upper !== null) lower = upper;
        }
        for (const field of ['capacity_rate', 'network_rate']) {
            const rate = scaledDecimal(profile[field] ?? '0', 6);
            if (rate === null) return null;
            total += used * rate;
        }
        total *= sign;
        const waiver = profile.fixed_waiver_up_to === null || profile.fixed_waiver_up_to === '' || profile.fixed_waiver_up_to === undefined ? null : scaledDecimal(profile.fixed_waiver_up_to, 3);
        const fixed = scaledDecimal(profile.fixed_charge ?? '0', 6);
        if (fixed === null) return null;
        if (waiver === null || signedUsage > waiver) total += fixed * 1000n;
    }
    const minimum = scaledDecimal(profile.minimum_charge ?? '0', 6);
    if (minimum === null) return null;
    const policy = profile.minimum_policy ?? (['blocks', 'whole_usage'].includes(method) ? 'monthly' : 'none');
    // The minimum charge would wipe out a credit, so it is not applied to negative usage.
    const minimumApplied = !credit && (policy === 'monthly' || (policy === 'positive_usage' && used !== null && used > 0n)) && total < minimum * 1000n;
    if (minimumApplied) total = minimum * 1000n;
    const amount = roundedCents(total);
    if (amount > 2147483647n || amount < -2147483647n) return null;
    return { amount: Number(amount), blocks, minimumApplied, usage };
}

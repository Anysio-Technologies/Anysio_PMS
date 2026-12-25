/** Turns the figures of one chart, already added up by the server, into an ECharts option. */

export const PALETTE = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
const OTHER = '#94a3b8';
const INK = '#4b5563';
const TEXT = { color: INK, fontFamily: 'Figtree, Arial, sans-serif', fontSize: 13 };

/**
 * Every kind of chart a person can pick. needs: 'split' = a second grouping, 'two' = two amounts, 'one' = one amount.
 * The server checks the same list (ReportDefinition::CHARTS).
 */
export const CHART_KINDS = {
    column: { name: 'Column', group: 'Compare', needs: '', icon: 'M4 20V10M10 20V4M16 20v-7M22 20H2' },
    bar: { name: 'Bar', group: 'Compare', needs: '', icon: 'M4 4h10M4 10h16M4 16h7M2 2v20' },
    combo: { name: 'Column and line', group: 'Compare', needs: 'two', icon: 'M5 20v-6M12 20v-9M19 20v-5M3 8l7-5 5 4 6-4' },
    radar: { name: 'Radar', group: 'Compare', needs: '', icon: 'M12 2l9 7-3.5 11h-11L3 9zM12 8l4 3-2 5h-4l-2-4z' },
    line: { name: 'Line', group: 'Over time', needs: '', icon: 'M3 17l6-6 4 3 8-9M2 21h20' },
    area: { name: 'Area', group: 'Over time', needs: '', icon: 'M3 19V12l6-5 5 4 7-6v14z' },
    stackarea: { name: 'Stacked area', group: 'Over time', needs: 'split', icon: 'M3 20v-5l6-3 5 2 7-4v10zM3 11l6-5 5 3 7-5' },
    stackcol: { name: 'Stacked column', group: 'Split into parts', needs: 'split', icon: 'M4 20V8h4v12M4 14h4M14 20V4h4v16M14 11h4M2 20h20' },
    stackbar: { name: 'Stacked bar', group: 'Split into parts', needs: 'split', icon: 'M2 5h13v4H2M8 5v4M2 14h19v4H2M13 14v4' },
    full: { name: '100% stacked', group: 'Split into parts', needs: 'split', icon: 'M4 3h5v18H4zM4 9h5M15 3h5v18h-5zM15 14h5' },
    sunburst: { name: 'Sunburst', group: 'Split into parts', needs: 'split', icon: 'M12 2a10 10 0 100 20 10 10 0 000-20zM12 8a4 4 0 100 8 4 4 0 000-8zM12 2v6M20.5 17l-5-3M3.5 17l5-3' },
    heat: { name: 'Heatmap', group: 'Split into parts', needs: 'split', icon: 'M3 3h18v18H3zM3 9h18M3 15h18M9 3v18M15 3v18' },
    pie: { name: 'Pie', group: 'Share of total', needs: 'one', icon: 'M12 2a10 10 0 1010 10H12zM16 2.5A10 10 0 0121.5 8H16z' },
    donut: { name: 'Donut', group: 'Share of total', needs: 'one', icon: 'M12 2a10 10 0 100 20 10 10 0 000-20zM12 7a5 5 0 100 10 5 5 0 000-10zM12 2v5M17 12h5' },
    rose: { name: 'Rose', group: 'Share of total', needs: 'one', icon: 'M12 12V3a9 9 0 019 9zM12 12h6a6 6 0 01-6 6zM12 12v4a4 4 0 01-4-4z' },
    tree: { name: 'Treemap', group: 'Share of total', needs: 'one', icon: 'M3 3h18v18H3zM12 3v18M12 11h9M3 15h9' },
    funnel: { name: 'Funnel', group: 'Share of total', needs: 'one', icon: 'M2 4h20l-4 6H6zM6 10h12l-3 6H9zM9 16h6v5H9z' },
};

const twoDecimals = value => Number(value).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** 26350 → "26.35k", for axes and labels inside the chart. */
export function shortNumber(value, money) {
    if (!money) return String(value);
    const size = Math.abs(value);
    if (size >= 1e6) return `${+(value / 1e6).toFixed(2)}m`;
    return size >= 1e3 ? `${+(value / 1e3).toFixed(2)}k` : String(+Number(value).toFixed(0));
}

/** An ECharts option, or a sentence when this kind of chart cannot show these figures. */
export function chartOption(chart, width) {
    if (chart.message) return chart.message;
    const { kind, money, categories } = chart;
    const needs = CHART_KINDS[kind].needs;
    const full = value => (money ? `RM ${twoDecimals(value)}` : String(value));
    const series = chart.series.map(part => ({ ...part, colour: part.colour === null ? OTHER : PALETTE[part.colour % PALETTE.length] }));
    const base = {
        animation: false, textStyle: TEXT, aria: { enabled: true }, color: PALETTE,
        tooltip: { trigger: 'item', valueFormatter: full, textStyle: { fontSize: 13 }, confine: true },
        legend: series.length > 1 ? { top: 0, left: 0, type: 'scroll', itemWidth: 12, itemHeight: 12, icon: 'roundRect', textStyle: TEXT } : undefined,
    };
    const colourOf = index => (chart.other && index === categories.length - 1 ? OTHER : PALETTE[index % PALETTE.length]);
    const context = { chart, kind, money, categories, series, base, width, full, colourOf, short: value => shortNumber(value, money) };

    if (needs === 'one' || kind === 'sunburst') {
        if (series.some(part => part.data.some(value => value < 0))) return 'This kind of chart cannot show a credit (minus) amount. Choose Column or Bar.';
        if (series.every(part => part.data.every(value => !value))) return 'Every amount is zero, so there is nothing to draw.';
    }
    if (needs === 'one') return shares(context);
    if (kind === 'sunburst') return sunburst(context);
    if (kind === 'radar') return radar(context);
    if (kind === 'heat') return heat(context);
    return axes(context);
}

function shares({ kind, categories, series, base, width, full, colourOf }) {
    const data = categories.map((name, index) => ({ name, value: series[0].data[index], itemStyle: { color: colourOf(index), borderColor: '#fff', borderWidth: 2 } }));
    const label = { ...TEXT, fontSize: 12, overflow: 'break' };
    const total = data.reduce((sum, item) => sum + item.value, 0) || 1;
    const words = item => `${item.name}\n${full(item.value)} (${Math.round(item.value / total * 100)}%)`;

    if (kind === 'tree') {
        const chip = { color: '#111827', backgroundColor: '#fff', padding: [3, 6], borderRadius: 4, fontSize: 12, lineHeight: 22 };
        return { ...base, series: [{ type: 'treemap', animation: false, roam: false, nodeClick: false, breadcrumb: { show: false }, left: 0, right: 0, top: 0, bottom: 0, data,
            label: { show: true, position: [8, 8], rich: { a: chip }, overflow: 'truncate', formatter: item => `{a|${item.name}}\n{a|${full(item.value)}}` } }] };
    }
    if (kind === 'funnel') {
        return { ...base, series: [{ type: 'funnel', left: '2%', width: '52%', top: 8, bottom: 8, gap: 2, data, label: { ...label, width: width * 0.32, position: 'right', formatter: words } }] };
    }
    const size = Math.min(width * 0.25, 84);
    return { ...base,
        // The names stand beside the circle, so long ones never run over it.
        legend: { type: 'scroll', orient: 'vertical', left: '54%', top: 'middle', itemWidth: 12, itemHeight: 12, itemGap: 12, icon: 'roundRect', selectedMode: false,
            textStyle: { ...label, lineHeight: 16, width: width * 0.46 - 24 }, formatter: name => words(data.find(item => item.name === name)) },
        series: [{ type: 'pie', center: ['28%', '50%'], roseType: kind === 'rose' ? 'area' : false,
            radius: { pie: size, donut: [size * 0.64, size], rose: [size * 0.17, size] }[kind], data, label: { show: false } }] };
}

function sunburst({ categories, series, base, width, colourOf }) {
    const data = categories.map((name, index) => ({ name, itemStyle: { color: colourOf(index) },
        children: series.filter(part => part.data[index] > 0).map(part => ({ name: part.name, value: part.data[index], itemStyle: { color: colourOf(index), opacity: 0.55 } })) }));
    return { ...base, legend: undefined, series: [{ type: 'sunburst', radius: ['12%', '98%'], nodeClick: false, data: data.filter(item => item.children.length),
        itemStyle: { borderColor: '#fff', borderWidth: 2 },
        label: { color: '#111827', fontSize: 11, rotate: 0, minAngle: 16, width: width < 420 ? 60 : 78, overflow: 'break' } }] };
}

function radar({ categories, series, base, width }) {
    if (categories.length < 3) return 'A radar chart needs at least 3 groups. Change "For each" or choose Column.';
    const max = Math.max(...series.flatMap(part => part.data)) || 1;
    return { ...base,
        // One word a line on a narrow chart, so the names at the sides stay inside it.
        radar: { radius: width < 420 ? '52%' : '62%', center: ['50%', '57%'], indicator: categories.map(name => ({ name: width < 560 ? name.replaceAll(' ', '\n') : name, max })),
            axisName: { color: INK, fontSize: 12, lineHeight: 14 } },
        series: [{ type: 'radar', data: series.map(part => ({ name: part.name, value: part.data, itemStyle: { color: part.colour }, lineStyle: { width: 2 }, areaStyle: { opacity: 0.12 } })) }] };
}

/** Room for each name under the chart, or beside it for a bar chart. Names are skipped only when they are too close together. */
function nameAxis({ categories, width }, sideways) {
    const room = (width - 60) / categories.length;
    const every = sideways ? categories.length <= 14 : room >= 54;
    return {
        type: 'category', data: categories, axisTick: { show: false }, axisLine: { lineStyle: { color: '#cbd5e1' } },
        axisLabel: { color: INK, fontSize: 12, interval: every ? 0 : 'auto', width: sideways ? Math.min(140, width * 0.28) : Math.max(44, room - 10), overflow: 'break', hideOverlap: !every },
    };
}

function heat(context) {
    const { categories, series, base, money, short } = context;
    const cells = series.flatMap((part, row) => part.data.map((value, column) => [column, row, value]));
    return { ...base, legend: undefined, grid: { left: 4, right: 16, top: 8, bottom: 52, containLabel: true },
        xAxis: { ...nameAxis(context, false), splitArea: { show: false } },
        yAxis: { type: 'category', data: series.map(part => part.name), axisTick: { show: false }, axisLabel: { color: INK } },
        visualMap: { min: Math.min(0, ...cells.map(cell => cell[2])), max: Math.max(...cells.map(cell => cell[2])) || 1, orient: 'horizontal', left: 'center', bottom: 0, itemHeight: 120, itemWidth: 12,
            inRange: { color: ['#edf5fe', '#84b9f3'] }, formatter: value => short(Math.round(value)), textStyle: { color: INK } },
        series: [{ type: 'heatmap', data: cells, itemStyle: { borderColor: '#fff', borderWidth: 2 },
            label: { show: categories.length < 9, color: '#111827', formatter: cell => short(money ? Math.round(cell.value[2]) : cell.value[2]) } }] };
}

function axes(context) {
    const { kind, money, categories, series, base, width, full, short } = context;
    const sideways = ['bar', 'stackbar'].includes(kind);
    const stacked = ['stackcol', 'stackbar', 'full', 'stackarea'].includes(kind);
    const percent = kind === 'full';
    const sums = categories.map((_, index) => series.reduce((sum, part) => sum + part.data[index], 0));
    // Amounts are written on the bars only while there is room for them.
    const labelled = !stacked && categories.length * series.length <= Math.min(12, width / 44);

    const values = { type: 'value', axisLabel: { color: INK, fontSize: 12, formatter: percent ? '{value}%' : short }, splitLine: { lineStyle: { color: '#eef0f3' } }, splitNumber: sideways && width < 420 ? 3 : 5, minInterval: money ? undefined : 1, max: percent ? 100 : undefined };
    const drawn = series.map((part, index) => {
        const line = ['line', 'area', 'stackarea'].includes(kind) || (kind === 'combo' && index > 0);
        const filled = ['area', 'stackarea'].includes(kind);
        const data = percent ? part.data.map((value, at) => (sums[at] ? +(value / sums[at] * 100).toFixed(1) : 0))
            : (stacked && !line ? part.data.map(value => value || null) : part.data);
        return {
            name: part.name, type: line ? 'line' : 'bar', stack: stacked ? 'all' : undefined, data,
            itemStyle: { color: part.colour, borderRadius: line || stacked ? 0 : (sideways ? [0, 4, 4, 0] : [4, 4, 0, 0]), borderColor: '#fff', borderWidth: stacked && !line ? 1 : 0 },
            lineStyle: { width: 2 }, symbol: 'circle', symbolSize: 8, areaStyle: filled ? { opacity: kind === 'area' ? 0.14 : 0.75 } : undefined,
            barMaxWidth: 36, barGap: '8%',
            label: { show: labelled && !line, position: sideways ? 'right' : 'top', color: INK, fontSize: 12, formatter: item => short(item.value) },
        };
    });
    const names = nameAxis(context, sideways);
    return { ...base,
        tooltip: { ...base.tooltip, trigger: 'axis', axisPointer: { type: drawn[0].type === 'bar' ? 'shadow' : 'line' }, valueFormatter: percent ? value => `${value}%` : full },
        grid: { left: 4, right: sideways ? 48 : 16, top: series.length > 1 ? 40 : 22, bottom: 4, containLabel: true },
        xAxis: sideways ? values : names, yAxis: sideways ? { ...names, inverse: true } : values, series: drawn };
}

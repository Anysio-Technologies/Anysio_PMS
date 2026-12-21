<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="route-name" content="{{ request()->route()?->getName() }}">
    <x-pwa-head />

    <title>{{ config('app.name', 'Anysio') }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('image/anysio_logo.png') }}">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">

    {{-- jQuery, Select2 and the Quill editor script are not used by any page, so they are no longer loaded.
         Page-only libraries (for example ApexCharts on the dashboard) are added with @push('scripts'). --}}

    <script>
        window.currentUser = {
            name: "{{ auth()->user()->name ?? '' }}"
        };
    </script>
    <!-- Date Picker -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/plugins/monthSelect/style.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/plugins/monthSelect/index.js"></script>

    @vite([
    'resources/css/app.css',
    'resources/js/app.js',
    'resources/js/tenants.js',
    'resources/js/userManagement.js',
    'resources/js/room.js',
    ])



    @stack('scripts')
</head>

<body class="font-sans antialiased">

    <div @if($fullHeight) data-chat-viewport @endif @class(['bg-gray-100', 'min-h-screen' => !$fullHeight, 'flex h-dvh flex-col overflow-hidden [&>nav]:shrink-0' => $fullHeight])>

        @include('layouts.navigation')

        @auth
            @can('read-handbook')
                <x-handbook.panel />
            @endcan
        @endauth

        @auth
        @php
        $mustPay = false;
        $earlyPaymentAvailable = false;
        // Viewing another account's settings must not run its subscription lifecycle.
        // With the Anysio hub, invoices are copies of the hub's; receipts uploaded here go to the hub for review.
        if (Gate::denies('super-admin')) {
            $effectiveUser = get_effective_user();
            $effectiveUserId = $effectiveUser ? $effectiveUser->id : auth()->id();

            $subscriptionService = app(\App\Services\SubscriptionService::class);
            // Login already runs this check; repeat it once a day per account for long sessions, not on every page.
            if ($effectiveUser && \Illuminate\Support\Facades\Cache::add('subscription.renewal-check.'.$effectiveUser->id.'.'.today()->toDateString(), true, now()->endOfDay())) {
                $subscriptionService->ensureRenewalInvoice($effectiveUser);
            }
            $userMgmt = \App\Models\UserManagement::where('user_id', $effectiveUserId)->first();
            $latestSubscriptionInvoice = \App\Models\Invoice::where('user_id', $effectiveUserId)
                ->where('context', 'subscription')
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->latest()->first();
            $mustPay = optional($effectiveUser)->role !== 'admin'
                && $subscriptionService->requiresPayment($userMgmt, $latestSubscriptionInvoice);
            $earlyPaymentAvailable = !$mustPay && $latestSubscriptionInvoice !== null
                && optional($effectiveUser)->role !== 'admin';
        }
        @endphp
        @endauth


        {{-- ========================================================= --}}
        {{-- GLOBAL INVOICE PREVIEW MODAL                              --}}
        {{-- ========================================================= --}}
        {{--
            这个必须存在于页面中，
            make_payment.blade.php 的 View Invoice
            才能通过 open-invoice-preview 事件打开它。
        --}}
        @include('components.preview-invoice-modal')
        @include('components.preview-agreement-modal')
        <x-modals.wallet-payment-summary />
        <x-modals.error-modal />

        @auth
        <div class="fixed bottom-4 left-4 right-4 z-[60] max-h-[calc(100dvh-2rem)] space-y-3 overflow-y-auto sm:left-auto sm:w-[26rem]">
            <x-push-notifications :notice="true" />
            <x-passkey-setup-prompt />
            <x-pwa-install :promptOnly="true" :notice="true" />
            @if($earlyPaymentAvailable ?? false)
                <x-ui.advance-payment-notice :expires-at="$userMgmt->end_date" :invoice-id="$latestSubscriptionInvoice->id" :floating="false" />
            @endif
        </div>
        @endauth


        {{-- ========================================================= --}}
        {{-- PAYMENT MODAL                                             --}}
        {{-- ========================================================= --}}
        {{--
            这里只保留一次 make_payment。
            之前你的 app.blade.php 引入了两次，会造成重复 Modal。
        --}}

        @if(($mustPay ?? false) || ($earlyPaymentAvailable ?? false))

        <main x-data="{ openPayment: true }" @class(['flex min-h-0 flex-1 flex-col' => $fullHeight])>

            @include(
            'components.modals.make_payment',
            ['invoice' => $latestSubscriptionInvoice, 'dismissible' => !$mustPay]
            )

            <x-auth-session-status class="mb-4" :status="session('status')" />

            @isset($header)
            <header class="bg-white shadow">
                <div class="max-w-page mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    {{ $header }}
                </div>
            </header>
            @endisset

            {{ $slot }}

        </main>

        @else

        <main x-data="{ openPayment: false }" @class(['flex min-h-0 flex-1 flex-col' => $fullHeight])>

            <x-auth-session-status
                class="mb-4"
                :status="session('status')" />

            @isset($header)
            <header class="bg-white shadow">
                <div class="max-w-page mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    {{ $header }}
                </div>
            </header>
            @endisset

            {{ $slot }}

        </main>

        @endif

    </div>


    <script>
        // =========================================================
        // Toast 自动消失
        // =========================================================

        window.addEventListener('DOMContentLoaded', function() {

            const toasts = document.querySelectorAll('[id^="toast-"]');

            toasts.forEach(toast => {

                setTimeout(() => {

                    toast.style.transition = 'all 0.5s ease';
                    toast.style.opacity = '0';
                    toast.style.transform = 'translateX(100%)';

                    setTimeout(() => toast.remove(), 500);

                }, 5000);

            });

        });


        // =========================================================
        // GLOBAL DOCUMENT PREVIEW ENGINE
        // Invoice & Receipt
        // =========================================================

        window.openDocumentPreview = function(
            type,
            content,
            baseVariables,
            items,
            title,
            extra = {}
        ) {

            if (!content) return;


            // -----------------------------------------------------
            // 1. 合并变量
            // -----------------------------------------------------

            let finalVariables = Object.assign({},
                baseVariables
            );

            if (extra.receiptVariables) {

                Object.assign(
                    finalVariables,
                    extra.receiptVariables
                );

            }


            console.log('[Receipt Debug] baseVariables:', baseVariables);
            console.log('[Receipt Debug] receiptVariables:', extra.receiptVariables);
            console.log('[Receipt Debug] finalVariables:', finalVariables);

            // -----------------------------------------------------
            // Receipt 专属变量
            // -----------------------------------------------------

            if (type === 'receipt') {

                let payDate =
                    extra.paymentDate || '—';

                let rNo =
                    extra.receiptNo || '—';

                let paidAmount =
                    extra.paidAmount || '0.00';

                let invoiceTotal =
                    extra.invoiceTotal || paidAmount;


                Object.assign(finalVariables, {

                    'receipt_number': rNo,
                    'receipt_no': rNo,

                    'issue_date': payDate,
                    'payment_date': payDate,
                    'receipt_date': payDate,

                    // Receipt item table shows the full invoice details.
                    // Therefore subtotal/invoice_total must represent the full invoice,
                    // while total_amount/amount_paid represent this specific receipt payment.
                    'subtotal_amount': invoiceTotal,
                    'invoice_total': invoiceTotal,

                    'total_amount': paidAmount,
                    'total': paidAmount,

                    'amount_paid': paidAmount,
                    'total_paid': paidAmount,
                    'paid_amount': paidAmount

                });

            }


            // -----------------------------------------------------
            // 2. 创建临时 HTML
            // -----------------------------------------------------

            let tempDiv =
                document.createElement('div');

            tempDiv.innerHTML = content;


            // -----------------------------------------------------
            // 3. 清除 GrapesJS 特殊背景
            // -----------------------------------------------------

            tempDiv
                .querySelectorAll(
                    '.gjs-variable-tag, [data-variable]'
                )
                .forEach(el => {

                    let varName =
                        el.getAttribute('data-variable');

                    if (
                        varName === 'invoice_duedate' ||
                        varName === 'invoice_status'
                    ) {
                        return;
                    }

                    el.style.backgroundColor =
                        'transparent';

                    el.style.color =
                        'inherit';

                    el.style.padding =
                        '0';

                });


            // Company logo images (user/tenant/owner_company_logo).
            window.fillDocumentTemplateImages?.(tempDiv, finalVariables);


            // -----------------------------------------------------
            // 4. 动态生成 Invoice / Receipt Items
            // -----------------------------------------------------

            let dynamicRows = '';


            if (type === 'invoice') {

                if (items && items.length > 0) {

                    items.forEach(item => {

                        const escapeItem = value => String(value).replace(/[&<>"']/g, char => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));
                        let itemDesc = escapeItem(item.name || item.fee_type?.name || item.description || 'Item');
                        if ((item.name || item.fee_type?.name) && item.description?.trim()) itemDesc += '<br><small>' + escapeItem(item.description) + '</small>';

                        let itemAmount =
                            item.amount || 0;


                        if (
                            typeof itemAmount === 'number' &&
                            itemAmount > 100
                        ) {

                            itemAmount =
                                (itemAmount / 100).toFixed(2);

                        } else if (
                            typeof itemAmount === 'number'
                        ) {

                            itemAmount =
                                parseFloat(itemAmount).toFixed(2);

                        }


                        dynamicRows += `
                            <tr style="border-bottom: 1px solid #e2e8f0;">
                                <td style="padding: 12px 15px; color: #0f172a;">
                                    ${itemDesc}
                                </td>

                                <td style="padding: 12px 15px; text-align: center; color: #475569;">
                                    1
                                </td>

                                <td style="padding: 12px 15px; text-align: right; color: #475569;">
                                    RM ${itemAmount}
                                </td>

                                <td style="padding: 12px 15px; text-align: right; color: #0f172a; font-weight: 500;">
                                    RM ${itemAmount}
                                </td>
                            </tr>
                        `;

                    });

                } else {

                    dynamicRows = `
                        <tr>
                            <td colspan="4"
                                style="padding: 12px 15px; text-align: center; color: #94a3b8; font-style: italic;">
                                No items recorded.
                            </td>
                        </tr>
                    `;

                }

            } else if (type === 'receipt') {

                if (items && items.length > 0) {

                    items.forEach(item => {

                        const escapeItem = value => String(value).replace(/[&<>"']/g, char => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));
                        let itemDesc = escapeItem(item.name || item.fee_type?.name || item.description || 'Item');
                        if ((item.name || item.fee_type?.name) && item.description?.trim()) itemDesc += '<br><small>' + escapeItem(item.description) + '</small>';

                        // Add billing period to Monthly Rental on receipt
                        const billingPeriod =
                            finalVariables.billing_period || '';

                        if (
                            billingPeriod &&
                            itemDesc.toLowerCase().includes('monthly rental')
                        ) {
                            itemDesc = `${itemDesc} - ${billingPeriod}`;
                        }

                        console.log('Receipt billingPeriod:', billingPeriod);
                        console.log('Receipt itemDesc:', itemDesc);


                        let itemAmount =
                            item.amount || 0;

                        if (
                            typeof itemAmount === 'number' &&
                            itemAmount > 100
                        ) {

                            itemAmount =
                                (itemAmount / 100).toFixed(2);

                        } else if (
                            typeof itemAmount === 'number'
                        ) {

                            itemAmount =
                                parseFloat(itemAmount).toFixed(2);

                        }

                        dynamicRows += `
                <tr style="border-bottom: 1px solid #e2e8f0;">

                    <td style="padding: 12px 15px; color: #0f172a;">
                        ${itemDesc}
                    </td>

                    <td style="padding: 12px 15px; text-align: center; color: #475569;">
                        1
                    </td>

                    <td style="padding: 12px 15px; text-align: right; color: #475569;">
                        RM ${itemAmount}
                    </td>

                    <td style="padding: 12px 15px; text-align: right; color: #0f172a; font-weight: 500;">
                        RM ${itemAmount}
                    </td>

                </tr>
            `;

                    });

                } else {

                    dynamicRows = `
            <tr>
                <td colspan="4"
                    style="padding: 12px 15px; text-align: center; color: #94a3b8; font-style: italic;">
                    No invoice items recorded.
                </td>
            </tr>
        `;

                }

            }

            // -----------------------------------------------------
            // 5. 找到 Dynamic Items 的 tbody
            // -----------------------------------------------------

            if (
                type === 'invoice' ||
                type === 'receipt'
            ) {

                let tbody = null;


                let allNodes =
                    Array.from(
                        tempDiv.querySelectorAll(
                            'td, th, span, div, p'
                        )
                    );


                let targetNode =
                    allNodes.find(el =>
                        el.textContent.includes('⚙️') ||
                        el.textContent.includes('Dynamic Receipt Items') ||
                        el.textContent.includes('Dynamic Invoice Items')
                    );


                if (targetNode) {

                    tbody =
                        targetNode.closest('tbody');

                }


                if (!tbody) {

                    tbody =
                        tempDiv.querySelector(
                            'tbody[id^="dynamic-receipt-tbody"]'
                        ) ||
                        tempDiv.querySelector(
                            'tbody[id^="dynamic-invoice-tbody"]'
                        );

                }


                if (tbody) {

                    tbody.innerHTML =
                        dynamicRows;

                }

            }


            content =
                tempDiv.innerHTML;


            // -----------------------------------------------------
            // 6. 变量替换
            // -----------------------------------------------------

            content = window.replaceDocumentTemplateVariables(content, finalVariables);

            // =====================================================
            // 7. 根据类型打开对应 Modal
            // =====================================================

            window.dispatchEvent(new CustomEvent(
                extra.previewTarget === 'agreement' ? 'open-lease-preview' : 'open-invoice-preview', {
                    detail: { title, content, requestId: extra.previewRequestId }
                }
            ));
            document.body.style.overflow =
                'hidden';

        };
    </script>

@php
    // Tell the chatbot which lease / invoice this page shows (a hint; its tools check access).
    app(\App\Chatbot\ChatbotTools::class)->applyPhotoSwitch();
    $chatbotLease = request()->route('lease');
    $chatbotInvoice = request()->route('invoice');
    $chatbotContext = array_filter([
        'lease_id' => is_object($chatbotLease) ? (string) $chatbotLease->getKey() : (is_string($chatbotLease) ? $chatbotLease : null),
        'invoice_id' => is_object($chatbotInvoice) ? (string) $chatbotInvoice->getKey() : (is_string($chatbotInvoice) ? $chatbotInvoice : null),
        'invoice_no' => is_object($chatbotInvoice) ? $chatbotInvoice->invoice_no : null,
    ]);
@endphp
{{-- A company can be switched off on Administration > Chatbot Tools. Token counts are for platform admins only. --}}
@if (app(\App\Chatbot\ChatbotAllowance::class)->isOnFor(auth()->user()))
<x-chatbot.widget title="Anysio Assistant" :context="$chatbotContext" :show-tokens="\Illuminate\Support\Facades\Gate::allows('super-admin')" />
@endif
</body>

</html>

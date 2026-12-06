import { onUnmounted, ref, watch } from 'vue';

export function usePlatformInvoiceQuote(getPropInvoice) {
    const initialProp = getPropInvoice();
    const invoice = ref(initialProp ? { ...initialProp } : null);
    const quoteLoading = ref(false);
    const quoteError = ref('');
    const quoteData = ref(initialProp?.initial_quote ?? null);
    const amountChangedNotice = ref('');

    let quotePollTimer = null;
    let shouldRefreshCallback = () => true;

    watch(
        getPropInvoice,
        (next) => {
            invoice.value = next ? { ...next } : null;
            if (next?.initial_quote) {
                quoteData.value = next.initial_quote;
            }
        },
        { deep: true }
    );

    const fetchQuote = async ({ silent = false } = {}) => {
        if (!invoice.value?.id) return null;

        if (!silent) {
            quoteLoading.value = true;
            quoteError.value = '';
            amountChangedNotice.value = '';
        }

        try {
            const response = await fetch(route('platform.invoices.ai_quote', invoice.value.id), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify({}),
            });

            const data = await response.json();

            if (!response.ok) {
                if (!silent) {
                    quoteError.value = data.message || 'Unable to check latest ELARA AI usage.';
                }
                return null;
            }

            const previousTotal = Number(invoice.value?.total_amount_kes ?? 0);
            const nextTotal = Number(data.new_total_kes ?? previousTotal);

            quoteData.value = data;
            if (invoice.value && data.new_total_kes !== undefined) {
                invoice.value = {
                    ...invoice.value,
                    total_amount_kes: nextTotal,
                    ai_metered_amount_kes: Number(data.total_ai_kes ?? invoice.value.ai_metered_amount_kes ?? 0),
                };
            }

            if (silent && Math.abs(nextTotal - previousTotal) >= 0.01) {
                amountChangedNotice.value = `Invoice updated to KES ${nextTotal.toLocaleString('en-KE', { minimumFractionDigits: 2 })} to reflect latest ELARA AI usage.`;
            }

            return data;
        } catch (err) {
            if (!silent) {
                quoteError.value = 'Network error while checking latest AI usage.';
            }
            return null;
        } finally {
            if (!silent) {
                quoteLoading.value = false;
            }
        }
    };

    const handleVisibilityOrFocus = () => {
        if (document.visibilityState === 'visible' && shouldRefreshCallback()) {
            fetchQuote({ silent: true });
        }
    };

    const startQuotePolling = (canRefresh = () => true, intervalMs = 5000) => {
        stopQuotePolling();
        shouldRefreshCallback = canRefresh;

        window.addEventListener('focus', handleVisibilityOrFocus);
        document.addEventListener('visibilitychange', handleVisibilityOrFocus);

        quotePollTimer = setInterval(() => {
            if (shouldRefreshCallback()) {
                fetchQuote({ silent: true });
            }
        }, intervalMs);
    };

    const stopQuotePolling = () => {
        if (quotePollTimer) {
            clearInterval(quotePollTimer);
            quotePollTimer = null;
        }
        window.removeEventListener('focus', handleVisibilityOrFocus);
        document.removeEventListener('visibilitychange', handleVisibilityOrFocus);
    };

    const applyAmountChangedQuote = (quote, message) => {
        if (!quote) return;
        quoteData.value = quote;
        if (invoice.value && quote.new_total_kes !== undefined) {
            invoice.value = {
                ...invoice.value,
                total_amount_kes: Number(quote.new_total_kes),
                ai_metered_amount_kes: Number(quote.total_ai_kes ?? invoice.value.ai_metered_amount_kes ?? 0),
            };
        }
        amountChangedNotice.value = message || `Your total changed to KES ${Number(quote.new_total_kes || 0).toLocaleString('en-KE', { minimumFractionDigits: 2 })} because of additional AI usage. Please review and confirm again.`;
    };

    onUnmounted(() => {
        stopQuotePolling();
    });

    return {
        invoice,
        quoteLoading,
        quoteError,
        quoteData,
        amountChangedNotice,
        fetchQuote,
        startQuotePolling,
        stopQuotePolling,
        applyAmountChangedQuote,
    };
}

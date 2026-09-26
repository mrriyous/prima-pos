import { router, usePage } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    reactive,
    ref,
    toValue,
    watch,
    type MaybeRefOrGetter,
} from 'vue';
import { toast } from 'vue-sonner';
import { barcodesMatch, looksLikeBarcode } from '@/lib/barcode';
import { notifySuccess } from '@/lib/notify';
import { printerErrorMessage } from '@/lib/printer/connection';
import { printCheckoutReceipt } from '@/lib/printer/print';
import {
    discountAmount,
    itemDiscountAmount,
    itemGrossSubtotal,
    productCodes,
    type CartItem,
    type DiscountMode,
    type DiscountPanel,
    type Product,
} from '@/lib/pos';
import { errorMessage, validationErrors } from '@/services/api';
import {
    checkout,
    holdTransaction,
    listHeldTransactions,
    recallHeldTransaction,
    type CheckoutPaymentMethod,
    type HeldCartState,
    type HeldTransaction,
} from '@/services/api/pos';

export function usePosTransaction(
    productsSource: MaybeRefOrGetter<Product[]>,
    focusScanner: () => void,
    paymentMethodsSource: MaybeRefOrGetter<CheckoutPaymentMethod[]>,
) {
    const page = usePage();
    const products = computed(() => toValue(productsSource));
    const paymentMethods = computed(() => toValue(paymentMethodsSource));
    const search = ref('');
    const debouncedSearch = ref('');
    const searchLoading = ref(false);
    const scannerBuffer = ref('');
    const productAlert = ref('');
    const cart = ref<CartItem[]>([]);
    const paymentMethod = ref('cash');
    const paymentFields = ref<Record<string, string>>({});
    const amountReceived = ref<number | null>(null);
    const processing = ref(false);
    const idempotencyKey = ref(crypto.randomUUID());
    const errors = ref<Record<string, string>>({});
    const discountPanel = ref<DiscountPanel>(null);
    const selectedDiscountItemId = ref<number | null>(null);
    const receiptDiscountMode = ref<DiscountMode>('amount');
    const receiptDiscountValue = ref(0);
    const receiptDiscountReason = ref('');
    const heldTransactions = ref<HeldTransaction[]>([]);
    const recallDialogOpen = ref(false);
    const heldActionProcessing = ref(false);
    const heldTransactionsLoading = ref(false);
    const recallingHeldTransactionId = ref<number | null>(null);

    let searchTimer: ReturnType<typeof setTimeout> | undefined;
    let alertTimer: ReturnType<typeof setTimeout> | undefined;

    const activeShift = computed(() => page.props.activeShift);
    const selectedDiscountItem = computed(
        () =>
            cart.value.find(
                (item) => item.product_unit_id === selectedDiscountItemId.value,
            ) ?? null,
    );
    const selectedDiscountItemIndex = computed(() =>
        selectedDiscountItem.value
            ? cart.value.findIndex(
                  (item) =>
                      item.product_unit_id ===
                      selectedDiscountItem.value?.product_unit_id,
              )
            : -1,
    );
    const searchResults = computed(() => {
        const query = debouncedSearch.value.trim().toLowerCase();
        if (!query) return [];
        return products.value
            .filter(
                (product) =>
                    product.name.toLowerCase().includes(query) ||
                    product.sku.toLowerCase().includes(query) ||
                    productCodes(product).some((barcode) =>
                        barcode.toLowerCase().includes(query),
                    ),
            )
            .slice(0, 8);
    });
    const subtotal = computed(() =>
        cart.value.reduce(
            (total, item) => total + item.selling_price * item.quantity,
            0,
        ),
    );
    const itemDiscountTotal = computed(() =>
        cart.value.reduce((sum, item) => sum + itemDiscountAmount(item), 0),
    );
    const receiptDiscountBase = computed(() =>
        Math.max(0, subtotal.value - itemDiscountTotal.value),
    );
    const receiptDiscountAmount = computed(() =>
        discountAmount(
            receiptDiscountMode.value,
            receiptDiscountValue.value,
            receiptDiscountBase.value,
        ),
    );
    const receiptDiscountPercentage = computed(() =>
        receiptDiscountMode.value === 'percent' &&
        receiptDiscountAmount.value > 0
            ? Number(receiptDiscountValue.value || 0)
            : null,
    );
    const totalDiscount = computed(
        () => itemDiscountTotal.value + receiptDiscountAmount.value,
    );
    const total = computed(() =>
        Math.max(0, subtotal.value - totalDiscount.value),
    );
    const selectedPaymentMethod = computed(
        () =>
            paymentMethods.value.find(
                (method) => method.code === paymentMethod.value,
            ) ??
            paymentMethods.value[0] ??
            null,
    );
    const isCashPayment = computed(
        () => selectedPaymentMethod.value?.affects_cash_drawer === true,
    );
    const paid = computed(() =>
        isCashPayment.value ? Number(amountReceived.value || 0) : total.value,
    );
    const change = computed(() => Math.max(0, paid.value - total.value));
    const itemCount = computed(() =>
        cart.value.reduce((count, item) => count + item.quantity, 0),
    );
    const checkoutBlocked = computed(() => {
        if (processing.value || !cart.value.length || !activeShift.value) {
            return true;
        }
        if (isCashPayment.value && paid.value < total.value) {
            return true;
        }
        if (selectedPaymentMethod.value) {
            for (const field of selectedPaymentMethod.value.fields) {
                if (
                    field.required &&
                    !(paymentFields.value[field.key] ?? '').trim()
                ) {
                    return true;
                }
            }
        }
        if (receiptDiscountAmount.value > receiptDiscountBase.value) {
            return true;
        }
        return cart.value.some((item) => {
            const discount = itemDiscountAmount(item);
            return discount > itemGrossSubtotal(item);
        });
    });

    watch(search, (value) => {
        if (searchTimer) clearTimeout(searchTimer);
        if (!value.trim()) {
            debouncedSearch.value = '';
            searchLoading.value = false;
            return;
        }
        searchLoading.value = true;
        searchTimer = setTimeout(() => {
            debouncedSearch.value = value;
            searchLoading.value = false;
        }, 300);
    });
    watch(
        [
            cart,
            receiptDiscountMode,
            receiptDiscountValue,
            receiptDiscountReason,
            paymentMethod,
            paymentFields,
            amountReceived,
        ],
        () => {
            if (!processing.value) idempotencyKey.value = crypto.randomUUID();
        },
        { deep: true },
    );

    watch(
        paymentMethods,
        (methods) => {
            if (!methods.length) {
                return;
            }
            if (
                !methods.some((method) => method.code === paymentMethod.value)
            ) {
                paymentMethod.value = methods[0].code;
            }
        },
        { immediate: true },
    );

    function showProductAlert(message: string): void {
        productAlert.value = message;
        if (alertTimer) clearTimeout(alertTimer);
        alertTimer = setTimeout(() => {
            productAlert.value = '';
        }, 2400);
    }

    function dismissSearch(): void {
        if (searchTimer) clearTimeout(searchTimer);
        search.value = '';
        debouncedSearch.value = '';
        searchLoading.value = false;
    }

    function resetReceiptDiscount(): void {
        receiptDiscountMode.value = 'amount';
        receiptDiscountValue.value = 0;
        receiptDiscountReason.value = '';
    }

    function clearCart(): void {
        cart.value = [];
        resetReceiptDiscount();
        discountPanel.value = null;
        selectedDiscountItemId.value = null;
        focusScanner();
    }

    function resetDraft(): void {
        cart.value = [];
        resetReceiptDiscount();
        discountPanel.value = null;
        selectedDiscountItemId.value = null;
        paymentMethod.value = paymentMethods.value[0]?.code ?? 'cash';
        paymentFields.value = {};
        amountReceived.value = null;
        idempotencyKey.value = crypto.randomUUID();
    }

    function openDiscountPanel(panel: Exclude<DiscountPanel, null>): void {
        if (!cart.value.length) return;
        const isOpening = discountPanel.value !== panel;
        if (panel === 'item' && isOpening) {
            selectedDiscountItemId.value =
                cart.value.at(-1)?.product_unit_id ?? null;
        }
        discountPanel.value = isOpening ? panel : null;
    }

    function closeDiscountPanel(): void {
        discountPanel.value = null;
    }

    function clearItemDiscount(item: CartItem): void {
        item.discountMode = 'amount';
        item.discountValue = 0;
        item.discountReason = '';
    }

    function clearReceiptDiscount(): void {
        resetReceiptDiscount();
    }

    function addProduct(product: Product, scanned: string | null = null): void {
        if (product.stock_quantity < 1) {
            showProductAlert(`Stok ${product.name} habis.`);
            focusScanner();
            return;
        }
        const barcode = scanned || product.barcode;
        const existing = cart.value.find(
            (item) => item.product_unit_id === product.product_unit_id,
        );
        if (existing) {
            if (existing.quantity >= product.stock_quantity)
                toast.warning(
                    `Stok ${product.name} hanya ${product.stock_label}.`,
                );
            else existing.quantity++;
            if (barcode) existing.barcode = barcode;
        } else {
            cart.value.unshift({
                ...product,
                quantity: 1,
                barcode,
                discountMode: 'amount',
                discountValue: 0,
                discountReason: '',
            });
        }
        dismissSearch();
        scannerBuffer.value = '';
        focusScanner();
    }

    function commitSearch(rawQuery = search.value): void {
        const query = rawQuery.trim();
        if (!query) return;
        const exact = products.value.find(
            (product) =>
                productCodes(product).some((barcode) =>
                    barcodesMatch(barcode, query),
                ) || product.sku.toLowerCase() === query.toLowerCase(),
        );
        if (exact) {
            const scanned = productCodes(exact).some((barcode) =>
                barcodesMatch(barcode, query),
            )
                ? query
                : null;
            addProduct(exact, scanned);
            return;
        }
        const lowered = query.toLowerCase();
        const matches = products.value.filter(
            (product) =>
                product.name.toLowerCase().includes(lowered) ||
                product.sku.toLowerCase().includes(lowered) ||
                productCodes(product).some((barcode) =>
                    barcode.toLowerCase().includes(lowered),
                ),
        );
        if (matches.length === 1) {
            addProduct(
                matches[0],
                looksLikeBarcode(query) &&
                    productCodes(matches[0]).some((barcode) =>
                        barcodesMatch(barcode, query),
                    )
                    ? query
                    : null,
            );
            return;
        }
        if (matches.length) toast.error('Pilih produk dari hasil pencarian.');
        else
            showProductAlert(`Barcode atau produk “${query}” tidak ditemukan.`);
    }

    function updateQuantity(item: CartItem, changeBy: number): void {
        item.quantity = Math.min(
            item.stock_quantity,
            Math.max(1, item.quantity + changeBy),
        );
        if (item.discountMode === 'amount') {
            item.discountValue = Math.min(
                Number(item.discountValue || 0),
                itemGrossSubtotal(item),
            );
        }
        focusScanner();
    }

    function removeItem(productUnitId: number): void {
        cart.value = cart.value.filter(
            (item) => item.product_unit_id !== productUnitId,
        );
        focusScanner();
    }

    async function loadHeldTransactions(): Promise<void> {
        heldTransactionsLoading.value = true;
        try {
            const response = await listHeldTransactions();
            heldTransactions.value = response.data.data;
        } catch (error) {
            toast.error(
                errorMessage(error, 'Transaksi Hold belum dapat dimuat.'),
            );
        } finally {
            heldTransactionsLoading.value = false;
        }
    }

    async function openRecallDialog(): Promise<void> {
        if (cart.value.length || !activeShift.value) return;
        closeDiscountPanel();
        recallDialogOpen.value = true;
        await loadHeldTransactions();
    }

    async function holdCurrentTransaction(): Promise<void> {
        if (!cart.value.length || !activeShift.value) return;
        heldActionProcessing.value = true;
        errors.value = {};
        closeDiscountPanel();
        try {
            const response = await holdTransaction({
                items: cart.value.map((item) => ({
                    product_id: item.id,
                    product_unit_id: item.product_unit_id,
                    barcode: item.barcode,
                    quantity: item.quantity,
                    discount_mode: item.discountMode,
                    discount_value: Number(item.discountValue || 0),
                    discount_reason: item.discountReason.trim() || null,
                })),
                receipt_discount: {
                    mode: receiptDiscountMode.value,
                    value: Number(receiptDiscountValue.value || 0),
                    reason: receiptDiscountReason.value.trim() || null,
                },
                payment: {
                    method: paymentMethod.value,
                    reference:
                        Object.values(paymentFields.value)
                            .find((value) => value.trim())
                            ?.trim() || null,
                    fields: { ...paymentFields.value },
                    amount_received: amountReceived.value,
                },
            });
            resetDraft();
            notifySuccess(response.data.message);
        } catch (error) {
            errors.value = validationErrors(error);
            toast.error(errorMessage(error, 'Transaksi belum dapat di-Hold.'));
        } finally {
            heldActionProcessing.value = false;
            focusScanner();
        }
    }

    function restoreHeldState(state: HeldCartState): void {
        cart.value = state.items.map((heldItem) => {
            const product = products.value.find(
                (candidate) =>
                    candidate.product_unit_id === heldItem.product_unit_id,
            );
            if (!product) {
                throw new Error('Produk transaksi Hold tidak tersedia.');
            }

            return {
                ...product,
                barcode: heldItem.barcode || product.barcode,
                quantity: heldItem.quantity,
                discountMode: heldItem.discount_mode,
                discountValue: heldItem.discount_value,
                discountReason: heldItem.discount_reason || '',
            };
        });
        receiptDiscountMode.value = state.receipt_discount.mode;
        receiptDiscountValue.value = state.receipt_discount.value;
        receiptDiscountReason.value = state.receipt_discount.reason || '';
        paymentMethod.value = state.payment.method;
        paymentFields.value = {
            ...state.payment.fields,
        };
        if (
            state.payment.reference &&
            Object.keys(paymentFields.value).length === 0
        ) {
            paymentFields.value = { referensi: state.payment.reference };
        }
        amountReceived.value = state.payment.amount_received;
        idempotencyKey.value = crypto.randomUUID();
    }

    async function recallTransaction(id: number): Promise<void> {
        if (cart.value.length || recallingHeldTransactionId.value !== null)
            return;
        recallingHeldTransactionId.value = id;
        heldActionProcessing.value = true;
        try {
            const response = await recallHeldTransaction(id);
            restoreHeldState(response.data.held_transaction.cart_state);
            heldTransactions.value = heldTransactions.value.filter(
                (transaction) => transaction.id !== id,
            );
            recallDialogOpen.value = false;
            notifySuccess(response.data.message);
        } catch (error) {
            toast.error(
                errorMessage(error, 'Transaksi belum dapat di-Recall.'),
            );
            await loadHeldTransactions();
        } finally {
            recallingHeldTransactionId.value = null;
            heldActionProcessing.value = false;
            focusScanner();
        }
    }

    async function submitCheckout(): Promise<void> {
        if (!activeShift.value) {
            toast.error('Buka Shift dulu.');
            return;
        }
        processing.value = true;
        errors.value = {};
        try {
            const response = await checkout({
                idempotency_key: idempotencyKey.value,
                items: cart.value.map((item) => ({
                    product_id: item.id,
                    product_unit_id: item.product_unit_id,
                    barcode: item.barcode,
                    quantity: item.quantity,
                    discount: itemDiscountAmount(item),
                    discount_percentage:
                        item.discountMode === 'percent'
                            ? Number(item.discountValue || 0)
                            : null,
                    discount_reason:
                        itemDiscountAmount(item) > 0 &&
                        item.discountReason.trim()
                            ? item.discountReason.trim()
                            : null,
                })),
                discount: receiptDiscountAmount.value,
                discount_percentage: receiptDiscountPercentage.value,
                discount_reason:
                    receiptDiscountAmount.value > 0 &&
                    receiptDiscountReason.value.trim()
                        ? receiptDiscountReason.value.trim()
                        : null,
                payment_method: paymentMethod.value,
                payment_reference:
                    Object.values(paymentFields.value)
                        .find((value) => value.trim())
                        ?.trim() || null,
                payment_fields: { ...paymentFields.value },
                amount_received: paid.value,
            });
            notifySuccess(
                `${response.data.message} ${response.data.sale.invoice_number}`,
            );
            try {
                await printCheckoutReceipt(response.data.sale, {
                    name: String(page.props.business?.name ?? page.props.name),
                    address: page.props.business?.address,
                    phone: page.props.business?.phone,
                    receiptFooter: page.props.business?.receipt_footer,
                });
            } catch (printError) {
                toast.error(
                    printerErrorMessage(
                        printError,
                        'Pembayaran sudah tersimpan, tetapi struk belum tercetak.',
                    ),
                );
            }
            resetDraft();
            router.reload();
        } catch (error) {
            errors.value = validationErrors(error);
            toast.error(
                errorMessage(error, 'Pembayaran belum dapat diselesaikan.'),
            );
        } finally {
            processing.value = false;
            focusScanner();
        }
    }

    onBeforeUnmount(() => {
        if (searchTimer) clearTimeout(searchTimer);
        if (alertTimer) clearTimeout(alertTimer);
    });

    return reactive({
        search,
        searchLoading,
        scannerBuffer,
        productAlert,
        cart,
        paymentMethod,
        paymentFields,
        amountReceived,
        processing,
        errors,
        discountPanel,
        selectedDiscountItemId,
        receiptDiscountMode,
        receiptDiscountValue,
        receiptDiscountReason,
        heldTransactions,
        recallDialogOpen,
        heldActionProcessing,
        heldTransactionsLoading,
        recallingHeldTransactionId,
        activeShift,
        selectedDiscountItem,
        selectedDiscountItemIndex,
        searchResults,
        subtotal,
        itemDiscountTotal,
        receiptDiscountBase,
        receiptDiscountAmount,
        receiptDiscountPercentage,
        total,
        change,
        itemCount,
        checkoutBlocked,
        dismissSearch,
        clearCart,
        openDiscountPanel,
        closeDiscountPanel,
        clearItemDiscount,
        clearReceiptDiscount,
        addProduct,
        commitSearch,
        updateQuantity,
        removeItem,
        openRecallDialog,
        holdCurrentTransaction,
        recallTransaction,
        submitCheckout,
    });
}

import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/** Money as the console shows it, in the landlord's currency (`landlordCurrency`, shared). */
export function useMoney() {
    const page = usePage();
    const currency = computed(() => page.props.landlordCurrency ?? { code: 'EUR', symbol: '€' });
    const money = (amount) => `${currency.value.symbol}${Number(amount ?? 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    return { currency, money };
}

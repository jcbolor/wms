import { ref, watch } from 'vue';
import http from '../plugins/http';

const warehouses = ref([]);
let loading = null;

/**
 * The company's warehouses, loaded once, and the one this device last worked in.
 */
export function useWarehouses() {
    const stored = (() => {
        try {
            return Number(localStorage.getItem('warepro.warehouse')) || null;
        } catch {
            return null;
        }
    })();
    const warehouseId = ref(stored);

    loading ??= http.get('/api/warehouses').then(({ data }) => {
        warehouses.value = data.data.filter((warehouse) => warehouse.is_active);
    });

    loading.then(() => {
        if (!warehouses.value.some((warehouse) => warehouse.id === warehouseId.value)) {
            warehouseId.value = warehouses.value[0]?.id ?? null;
        }
    });

    watch(warehouseId, (id) => {
        try {
            localStorage.setItem('warepro.warehouse', String(id ?? ''));
        } catch {
            // Storage unavailable (private mode): the choice just isn't remembered.
        }
    });

    return { warehouses, warehouseId, ready: loading };
}

import { ref, watch } from 'vue';

/**
 * Server validation errors for a form, each cleared as soon as its field is edited,
 * so a corrected field stops showing red.
 */
export function useFieldErrors(form) {
    const errors = ref({});
    const snapshot = () => Object.fromEntries(Object.entries(form).map(([field, value]) => [field, JSON.stringify(value)]));
    let previous = snapshot();

    watch(form, () => {
        const current = snapshot();

        for (const field of Object.keys(current)) {
            if (current[field] !== previous[field]) {
                for (const key of Object.keys(errors.value)) {
                    if (key === field || key.startsWith(`${field}.`)) {
                        delete errors.value[key];
                    }
                }
            }
        }
        previous = current;
    }, { deep: true });

    return errors;
}

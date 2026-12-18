import { reactive, ref } from 'vue';
import http from '../plugins/http';
import { useNotifyStore } from '../stores/notify';
import { errorMessage, validationErrors } from '../lib/errors';
import { useFieldErrors } from './useFieldErrors';

/**
 * A dialog form: open it empty or with a record, then save with POST or PUT.
 * Validation errors land on their fields; anything else shows as a message.
 */
export function useForm(defaults) {
    const notify = useNotifyStore();
    const form = reactive({ ...defaults });
    const errors = useFieldErrors(form);
    const open = ref(false);
    const saving = ref(false);
    const editing = ref(null);

    function edit(record = null) {
        editing.value = record;
        Object.assign(form, { ...defaults }, record ? Object.fromEntries(Object.keys(defaults).map((key) => [key, record[key] ?? defaults[key]])) : {});
        errors.value = {};
        open.value = true;
    }

    async function submit({ create, update, payload = () => ({ ...form }), success }) {
        saving.value = true;
        errors.value = {};

        try {
            const url = editing.value ? update(editing.value) : create;
            const { data } = await (editing.value ? http.put(url, payload()) : http.post(url, payload()));
            notify.success(typeof success === 'function' ? success(data.data) : success);
            open.value = false;
            return data.data;
        } catch (error) {
            errors.value = validationErrors(error);
            if (!Object.keys(errors.value).length) {
                notify.error(errorMessage(error));
            }
            return null;
        } finally {
            saving.value = false;
        }
    }

    return { form, errors, open, saving, editing, edit, submit };
}

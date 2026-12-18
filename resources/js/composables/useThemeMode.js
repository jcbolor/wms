import { computed } from 'vue';
import { useTheme } from 'vuetify';

/**
 * Light or dark, remembered on this device.
 */
export function useThemeMode() {
    const theme = useTheme();
    const isDark = computed(() => theme.global.name.value === 'wareproDark');

    function set(mode) {
        theme.change(mode === 'dark' ? 'wareproDark' : 'warepro');
        try {
            localStorage.setItem('warepro.theme', mode);
        } catch {
            // Storage unavailable: the choice lasts for this visit only.
        }
    }

    return { isDark, set };
}

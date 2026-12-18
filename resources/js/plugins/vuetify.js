import 'vuetify/styles';
import '../styles/app.css';
import { createVuetify } from 'vuetify';
import { aliases, mdi } from 'vuetify/iconsets/mdi-svg';

// WarePro palette: dark blue and white, with a yellow accent for what is current or needs attention.
const navy = '#0B2A5B';
const yellow = '#F5C542';

function savedTheme() {
    try {
        return localStorage.getItem('warepro.theme') === 'dark' ? 'wareproDark' : 'warepro';
    } catch {
        return 'warepro';
    }
}

export default createVuetify({
    icons: {
        defaultSet: 'mdi',
        aliases,
        sets: { mdi },
    },
    theme: {
        defaultTheme: savedTheme(),
        themes: {
            warepro: {
                dark: false,
                colors: {
                    primary: navy,
                    'primary-darken-1': '#071D40',
                    secondary: '#2F5DA8',
                    brand: navy,
                    'on-brand': '#FFFFFF',
                    highlight: yellow,
                    'on-highlight': navy,
                    background: '#F4F6F9',
                    surface: '#FFFFFF',
                    'surface-variant': '#EEF2F8',
                    'on-surface-variant': navy,
                    info: '#2F5DA8',
                    success: '#1E7A4C',
                    warning: '#A86200',
                    error: '#C0392B',
                },
                variables: {
                    'border-color': navy,
                    'border-opacity': 0.12,
                },
            },
            wareproDark: {
                dark: true,
                colors: {
                    primary: '#9CC0F2',
                    'primary-darken-1': '#7FA8E0',
                    secondary: '#A9C2E6',
                    brand: '#07152B',
                    'on-brand': '#FFFFFF',
                    highlight: yellow,
                    'on-highlight': navy,
                    background: '#0B1628',
                    surface: '#122039',
                    'surface-variant': '#1B2B47',
                    'on-surface-variant': '#DCE6F5',
                    info: '#8FB4EC',
                    success: '#5CC48D',
                    warning: '#F0B44C',
                    error: '#F08A7E',
                },
                variables: {
                    'border-color': '#DCE6F5',
                    'border-opacity': 0.14,
                },
            },
        },
    },
    defaults: {
        VBtn: { rounded: 'lg' },
        VCard: { rounded: 'xl', flat: true, border: true },
        VTextField: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VTextarea: { variant: 'outlined', density: 'comfortable', color: 'primary', rows: 2, autoGrow: true },
        VSelect: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VAutocomplete: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VCombobox: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VSwitch: { color: 'primary', inset: true },
        VCheckbox: { color: 'primary' },
        VChip: { rounded: 'lg' },
        VDataTableServer: { hover: true, density: 'comfortable' },
        VDialog: { scrollable: true },
    },
});

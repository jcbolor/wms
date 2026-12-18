import 'vuetify/styles';
import '../styles/app.css';
import { createVuetify } from 'vuetify';
import { aliases, mdi } from 'vuetify/iconsets/mdi-svg';

// WarePro palette: dark blue and white.
const navy = '#0B2A5B';

export default createVuetify({
    icons: {
        defaultSet: 'mdi',
        aliases,
        sets: { mdi },
    },
    theme: {
        defaultTheme: 'warepro',
        themes: {
            warepro: {
                dark: false,
                colors: {
                    primary: navy,
                    'primary-darken-1': '#071D40',
                    secondary: '#2F5DA8',
                    accent: '#E8EEF8',
                    background: '#F5F7FB',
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
        },
    },
    defaults: {
        VBtn: { rounded: 'lg' },
        VCard: { rounded: 'lg', flat: true, border: true },
        VTextField: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VTextarea: { variant: 'outlined', density: 'comfortable', color: 'primary', rows: 2, autoGrow: true },
        VSelect: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VAutocomplete: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VSwitch: { color: 'primary', inset: true },
        VCheckbox: { color: 'primary' },
        VChip: { rounded: 'lg' },
        VDataTableServer: { hover: true, density: 'comfortable' },
        VDialog: { scrollable: true },
    },
});

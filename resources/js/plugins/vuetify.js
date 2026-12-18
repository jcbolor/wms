import 'vuetify/styles';
import { createVuetify } from 'vuetify';
import { aliases, mdi } from 'vuetify/iconsets/mdi-svg';

export default createVuetify({
    icons: {
        defaultSet: 'mdi',
        aliases,
        sets: { mdi },
    },
    theme: {
        defaultTheme: 'system',
        themes: {
            light: {
                colors: {
                    primary: '#1e3a5f',
                    secondary: '#4f6d8f',
                },
            },
            dark: {
                colors: {
                    primary: '#8db4e2',
                    secondary: '#a9bfd8',
                },
            },
        },
    },
    defaults: {
        VTextField: { variant: 'outlined', density: 'comfortable' },
        VBtn: { variant: 'flat' },
    },
});

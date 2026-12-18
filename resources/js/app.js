import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import vuetify from './plugins/vuetify';
// Loaded first so the browser's one-time "can be installed" signal is not missed.
import './composables/usePwaInstall';

createApp(App)
    .use(createPinia())
    .use(router)
    .use(vuetify)
    .mount('#app');

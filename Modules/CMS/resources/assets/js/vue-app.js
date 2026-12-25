import { createApp } from 'vue';
import WebsiteApp from './vue/WebsiteApp.vue';
import 'remixicon/fonts/remixicon.css';
const mount = document.getElementById('website-app');
const source = document.getElementById('website-payload');
if (mount && source) {
    const payload = JSON.parse(source.textContent);
    createApp(WebsiteApp, { payload }).mount(mount);
}

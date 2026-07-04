import { createApp } from 'vue';
import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.css';
import 'bootstrap';
import '../../css/frontend.css';
import FrontendLayout from './layouts/FrontendLayout.vue';
import router from './router';
import { refreshScrollAnimations, startScrollAnimations } from './animations';
import { applyMaintenanceMeta, loadMaintenanceStatus, maintenanceStatus } from './maintenance';
import { applyWebsiteSettings, loadSchemaMarkup, loadTrackingIntegrations, loadWebsiteSettings } from './siteSettings';

applyWebsiteSettings();
applyMaintenanceMeta();

createApp(FrontendLayout)
    .use(router)
    .mount('#frontend-app');

startScrollAnimations();
router.afterEach(() => window.setTimeout(refreshScrollAnimations, 80));

const loadRuntimeState = async () => {
    await Promise.all([
        loadWebsiteSettings(),
        loadMaintenanceStatus(),
    ]);

    if (! maintenanceStatus.enabled) {
        loadTrackingIntegrations();
        loadSchemaMarkup();
    }

    refreshScrollAnimations();
};

loadRuntimeState();

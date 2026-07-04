import { createRouter, createWebHistory } from 'vue-router';
import HomePage from '../pages/HomePage.vue';
import AboutPage from '../pages/AboutPage.vue';
import ServicesPage from '../pages/ServicesPage.vue';
import GalleryPage from '../pages/GalleryPage.vue';
import BlogPage from '../pages/BlogPage.vue';
import BlogDetails from '../pages/BlogDetails.vue';
import ContactPage from '../pages/ContactPage.vue';
import DynamicPage from '../pages/DynamicPage.vue';
import PortfolioIndex from '../pages/PortfolioIndex.vue';
import PortfolioShow from '../pages/PortfolioShow.vue';
import { trackPageView } from '../analytics';
import { loadRouteSeo } from '../siteSettings';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', name: 'home', component: HomePage },
        { path: '/about', name: 'about', component: AboutPage },
        { path: '/services', name: 'services', component: ServicesPage },
        { path: '/gallery', name: 'gallery', component: GalleryPage },
        { path: '/blog', name: 'blog', component: BlogPage },
        { path: '/blog/:slug', name: 'blog-details', component: BlogDetails },
        { path: '/portfolio', name: 'portfolio', component: PortfolioIndex },
        { path: '/portfolio/category/:slug', name: 'portfolio-category', component: PortfolioIndex },
        { path: '/portfolio/:slug', name: 'portfolio-show', component: PortfolioShow },
        { path: '/contact', name: 'contact', component: ContactPage },
        { path: '/:slug', name: 'dynamic-page', component: DynamicPage },
    ],
    scrollBehavior() {
        return { top: 0 };
    },
});

router.afterEach((to) => {
    if (! window.__MAINTENANCE_ACTIVE__) {
        loadRouteSeo(to.fullPath);
        window.setTimeout(() => trackPageView(to), 250);
    }
});

export default router;

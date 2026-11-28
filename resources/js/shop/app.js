import { createApp } from 'vue';
import 'bootstrap-icons/font/bootstrap-icons.css';
import Storefront from './Storefront.vue';
import './store.css';

const target = document.getElementById('shop');
if (target) {
    createApp(Storefront, { initial: JSON.parse(target.dataset.initial) }).mount(target);
}

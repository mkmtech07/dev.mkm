import { createApp } from 'vue';
import SellingScreen from './SellingScreen.vue';
import './terminal.css';

export function mountPos(element) {
    createApp(SellingScreen, { config: JSON.parse(element.dataset.config) }).mount(element);
}

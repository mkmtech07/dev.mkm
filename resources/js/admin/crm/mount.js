import { createApp } from 'vue';
import PipelineBoard from './PipelineBoard.vue';

export function mountPipeline(target) {
    createApp(PipelineBoard, {
        config: JSON.parse(target.dataset.config),
        csrf: document.querySelector('meta[name="csrf-token"]').content,
    }).mount(target);
}

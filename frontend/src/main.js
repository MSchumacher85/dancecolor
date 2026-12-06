import { createApp } from 'vue'
import App from './App.vue'

const root = document.querySelector('#app')
createApp(App, {
  catalogUrl: root.dataset.catalogUrl,
  calculateUrl: root.dataset.calculateUrl,
}).mount(root)

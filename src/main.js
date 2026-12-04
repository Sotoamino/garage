import { createApp } from 'vue'
import GarageApp from './views/GarageApp.vue'
import styles from './style.css?inline'

const styleElement = document.createElement('style')
styleElement.dataset.app = 'garage'
styleElement.textContent = styles
document.head.appendChild(styleElement)

createApp(GarageApp).mount('#garage-app')

// Garage 0.6.0 — full vehicle management workspace.

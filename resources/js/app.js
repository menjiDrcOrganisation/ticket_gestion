import './bootstrap';
import Alpine from 'alpinejs';
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);
Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
Chart.defaults.color = '#5C5C5C';
Chart.defaults.borderColor = '#E4E1DC';
window.Chart = Chart;

// Palette des graphiques (charte : rouge signature + neutres)
window.KIMIA_COLORS = {
    red: '#FF0000', action: '#D10000', noir: '#0A0A0B', muted: '#A3A3A3',
    series: ['#D10000', '#0A0A0B', '#FF6B6B', '#5C5C5C', '#FFB3B3', '#A3A3A3'],
};

/** Confirmation avant une action irréversible : <form x-data x-confirm="Message ?"> */
document.addEventListener('submit', (e) => {
    const msg = e.target.dataset.confirm;
    if (msg && !window.confirm(msg)) {
        e.preventDefault();
    }
});

window.Alpine = Alpine;
Alpine.start();

const showPageLoader = () => {
    const loader = document.getElementById('page-loader');
    if (loader) loader.hidden = false;
};

const hidePageLoader = () => {
    const loader = document.getElementById('page-loader');
    if (loader) {
        window.setTimeout(() => {
            loader.hidden = true;
        }, 180);
    }
};

window.addEventListener('DOMContentLoaded', hidePageLoader);
window.addEventListener('load', hidePageLoader);
window.addEventListener('pageshow', hidePageLoader);

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link || link.target === '_blank' || link.hasAttribute('download')) return;
    const href = link.getAttribute('href');
    if (href && !href.startsWith('#') && !href.startsWith('javascript:')) showPageLoader();
});

document.addEventListener('submit', (event) => {
    if (!event.defaultPrevented) showPageLoader();
});

const fallbackEventImage = (image) => {
    if (image.dataset.fallbackApplied) return;
    image.dataset.fallbackApplied = '1';
    image.src = document.body.dataset.eventImageFallback || '/brand/kimia-symbole-rouge.png';
};

document.querySelectorAll('img[data-event-image]').forEach((image) => {
    image.addEventListener('error', () => fallbackEventImage(image));
});
document.addEventListener('error', (event) => {
    if (event.target instanceof HTMLImageElement && event.target.matches('[data-event-image]')) {
        fallbackEventImage(event.target);
    }
}, true);

const hasUnsavedChanges = () => Array.from(document.querySelectorAll('input, textarea, select')).some((field) => {
    if (field.disabled || field.type === 'hidden' || field.type === 'password') return false;
    if (field.matches('[type="checkbox"], [type="radio"]')) return field.checked !== field.defaultChecked;
    return field.value !== (field.defaultValue ?? '');
});

const refreshInterval = window.setInterval(() => {
    if (document.hidden || hasUnsavedChanges()) return;
    showPageLoader();
    window.location.reload();
}, 60000);

window.addEventListener('beforeunload', () => window.clearInterval(refreshInterval));

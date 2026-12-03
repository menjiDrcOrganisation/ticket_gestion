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

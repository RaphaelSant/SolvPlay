import Alpine from 'alpinejs';
import { api, toast } from './http';
import mapExplorer from './components/map-explorer';
import locationPicker from './components/location-picker';
import managePanel from './components/manage-panel';
import liveBoard from './components/live-board';
import notifBell from './components/notif-bell';
import reportShare from './components/report-share';
import paymentStatus from './components/payment-status';
import chart from './components/chart';
import miniMap from './components/mini-map';
import imageResize from './components/image-resize';
import feedbackForm from './components/feedback-form';
import qrCode from './components/qr-code';
import tvPair from './components/tv-pair';
import setupPwa from './pwa';

window.Alpine = Alpine;
window.api = api;
window.toast = toast;

Alpine.data('mapExplorer', mapExplorer);
Alpine.data('locationPicker', locationPicker);
Alpine.data('managePanel', managePanel);
Alpine.data('liveBoard', liveBoard);
Alpine.data('notifBell', notifBell);
Alpine.data('reportShare', reportShare);
Alpine.data('paymentStatus', paymentStatus);
Alpine.data('chart', chart);
Alpine.data('miniMap', miniMap);
Alpine.data('imageResize', imageResize);
Alpine.data('feedbackForm', feedbackForm);
Alpine.data('qrCode', qrCode);
Alpine.data('tvPair', tvPair);

// Copiar texto para a área de transferência: <button x-data x-copy="'texto'">
Alpine.directive('copy', (el, { expression }, { evaluate }) => {
    el.addEventListener('click', async () => {
        const text = evaluate(expression);
        try {
            await navigator.clipboard.writeText(text);
            toast('Copiado!');
        } catch {
            window.prompt('Copie o texto:', text);
        }
    });
});

// Confirmação antes de enviar formulários destrutivos: <form x-data x-confirm="'Tem certeza?'">
Alpine.directive('confirm', (el, { expression }, { evaluate }) => {
    el.addEventListener('submit', (e) => {
        if (!window.confirm(evaluate(expression))) e.preventDefault();
    });
});

setupPwa(Alpine);
Alpine.start();

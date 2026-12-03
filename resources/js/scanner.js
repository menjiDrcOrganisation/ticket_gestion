import Alpine from 'alpinejs';
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';

/**
 * Écran de contrôle d'accès (thème nuit, charte Kimia).
 * Flux : scan → aperçu (lecture seule) → choix du nombre d'entrées → validation atomique côté serveur.
 */
function kimiaScanner(config) {
    return {
        state: 'idle', // idle | scanning | loading | preview | result
        result: null,
        quantite: 1,
        manualCode: '',
        cameraError: null,
        stats: config.stats || { entrees: 0, refus: 0 },
        history: [],
        reader: null,
        lastCode: null,
        lastAt: 0,

        init() {
            this.reader = new Html5Qrcode('qr-reader', { formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE], verbose: false });
            if (config.eventId) this.start();
        },

        async start() {
            this.cameraError = null;
            this.result = null;
            this.state = 'scanning';
            try {
                await this.reader.start(
                    { facingMode: 'environment' },
                    { fps: 12, qrbox: (w, h) => { const s = Math.floor(Math.min(w, h) * 0.72); return { width: s, height: s }; } },
                    (text) => this.onDecoded(text),
                    () => {}
                );
            } catch (e) {
                this.state = 'idle';
                this.cameraError = "Caméra indisponible. Autorise l'accès à la caméra ou saisis le code du billet.";
            }
        },

        async stop() {
            try { if (this.reader?.isScanning) await this.reader.stop(); } catch (e) {}
        },

        async onDecoded(text) {
            const now = Date.now();
            if (text === this.lastCode && now - this.lastAt < 3000) return; // anti double lecture
            this.lastCode = text; this.lastAt = now;
            await this.stop();
            this.vibrate(40);
            await this.preview(text);
        },

        async submitManual() {
            if (!this.manualCode.trim()) return;
            await this.stop();
            await this.preview(this.manualCode.trim().toUpperCase());
            this.manualCode = '';
        },

        async preview(code) {
            this.state = 'loading';
            const data = await this.post(config.previewUrl, { code, event_id: config.eventId });
            this.result = { ...data, code };
            this.quantite = 1;
            if (data.valid && data.billet && data.billet.restant === 1) {
                // Billet à une seule entrée restante : validation directe, sans étape inutile
                return this.consume();
            }
            this.state = data.valid ? 'preview' : 'result';
            if (!data.valid) this.feedback(false, data);
        },

        async consume() {
            if (!this.result?.code) return;
            this.state = 'loading';
            const data = await this.post(config.consumeUrl, { code: this.result.code, quantite: this.quantite, event_id: config.eventId });
            this.result = { ...data, code: this.result.code };
            this.state = 'result';
            this.feedback(data.valid, data);
        },

        feedback(ok, data) {
            if (ok) { this.stats.entrees += this.quantite; this.vibrate(80); }
            else { this.stats.refus += 1; this.vibrate([60, 60, 160]); }
            this.history.unshift({
                ok,
                nom: data.billet?.nom || '—',
                message: data.message,
                at: new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }),
            });
            this.history = this.history.slice(0, 6);
        },

        next() {
            this.result = null;
            this.start();
        },

        vibrate(p) { if (navigator.vibrate) navigator.vibrate(p); },

        async post(url, body) {
            try {
                const r = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf },
                    body: JSON.stringify(body),
                });
                if (r.status === 419) return { valid: false, status: 'session', message: 'Session expirée : recharge la page.' };
                if (r.status === 429) return { valid: false, status: 'throttle', message: 'Trop de scans en peu de temps. Patiente quelques secondes.' };
                const data = await r.json().catch(() => ({}));
                if (r.status === 422) return { valid: false, status: 'validation', message: data.message || 'Requête invalide.' };
                return data;
            } catch (e) {
                return { valid: false, status: 'reseau', message: 'Connexion perdue. Vérifie le réseau puis réessaie.' };
            }
        },
    };
}

// Page autonome (pas d'app.js) : le scanner démarre son propre Alpine.
window.Alpine = Alpine;
Alpine.data('kimiaScanner', kimiaScanner);
Alpine.start();

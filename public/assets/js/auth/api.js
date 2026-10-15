export class AuthApi {
    constructor(basePath) {
        this.basePath = basePath;
        this.csrfToken = '';
    }

    async session() {
        const data = await this.request('/api/v1/auth/session');
        this.csrfToken = data.csrfToken;
        return data;
    }

    async request(path, payload, extraHeaders = {}, timeoutMs = 12000) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), timeoutMs);
        try {
            const response = await fetch(this.basePath + path, this.options(payload, extraHeaders, controller.signal));
            const body = await response.json().catch(() => ({}));
            if (!response.ok) throw this.error(response, body);
            if (!body.data) throw new Error('Die Antwort konnte nicht gelesen werden. Bitte erneut versuchen.');
            if (body.data.csrfToken) this.csrfToken = body.data.csrfToken;
            return body.data;
        } catch (error) {
            if (error.name === 'AbortError' || error instanceof TypeError) {
                throw new Error('Die Verbindung konnte nicht bestätigt werden. Bitte prüfe deine Verbindung und versuche es erneut.');
            }
            throw error;
        } finally {
            clearTimeout(timeout);
        }
    }

    options(payload, extraHeaders, signal) {
        const multipart = payload instanceof FormData;
        return {
            method: payload ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', signal,
            headers: { Accept: 'application/json', ...(payload ? {
                ...(!multipart ? { 'Content-Type': 'application/json' } : {}), 'X-CSRF-Token': this.csrfToken,
            } : {}), ...extraHeaders },
            ...(payload ? { body: multipart ? payload : JSON.stringify(payload) } : {}),
        };
    }

    error(response, body) {
        const message = response.status >= 500 ? 'Die Anfrage konnte wegen eines Serverfehlers nicht abgeschlossen werden. Deine Eingaben bleiben erhalten. Bitte erneut versuchen.'
            : body.error?.message || 'Die Anfrage konnte nicht ausgeführt werden. Bitte erneut versuchen.';
        return Object.assign(new Error(message), { code: body.error?.code, status: response.status, fields: body.error?.fields || {} });
    }
}

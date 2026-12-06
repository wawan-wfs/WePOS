/**
 * Tiny JSON client for the endpoints that don't go through Inertia (POS, shifts).
 * Sends the CSRF token + `Accept: application/json` so Laravel answers validation errors with 422 JSON
 * instead of redirecting (which made `response.json()` throw before).
 */

export interface ApiResult<T = Record<string, unknown>> {
    ok: boolean;
    status: number;
    data: T & { success?: boolean; message?: string; errors?: Record<string, string[] | string> };
    /** First human-readable error message (message / first validation error) */
    error?: string;
}

function csrfToken(): string {
    const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (meta) return meta;
    const cookie = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.split('=')[1]) : '';
}

function firstError(data: ApiResult<unknown>['data']): string | undefined {
    if (data?.message && typeof data.message === 'string') {
        // Laravel's generic validation message is less useful than the first field error
        const errors = data.errors;
        if (errors && typeof errors === 'object') {
            const first = Object.values(errors)[0];
            const text = Array.isArray(first) ? first[0] : first;
            if (typeof text === 'string' && text) return data.message.startsWith('The given data') ? text : data.message;
        }
        return data.message;
    }
    return undefined;
}

export async function apiRequest<T = Record<string, unknown>>(
    url: string,
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE' = 'GET',
    body?: unknown
): Promise<ApiResult<T>> {
    try {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken(),
                ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
            },
            body: body !== undefined ? JSON.stringify(body) : undefined,
        });

        let data = {} as ApiResult<T>['data'];
        try {
            data = await response.json();
        } catch {
            /* non-JSON body (e.g. 419 page) */
        }

        if (response.status === 419) {
            return { ok: false, status: 419, data, error: 'Sesi berakhir. Muat ulang halaman lalu coba lagi.' };
        }
        if (response.status === 401) {
            return { ok: false, status: 401, data, error: 'Anda belum login. Muat ulang halaman.' };
        }

        const ok = response.ok && data.success !== false;
        return { ok, status: response.status, data, error: ok ? undefined : firstError(data) ?? `Terjadi kesalahan (${response.status}).` };
    } catch {
        return {
            ok: false,
            status: 0,
            data: {} as ApiResult<T>['data'],
            error: 'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.',
        };
    }
}

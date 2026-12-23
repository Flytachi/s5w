// The one way to the server. Requests go to /admin, which the application routes to its
// controllers on this port; the session is a cookie, so nothing to attach here.

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    public errors: Record<string, string[]> | null = null,
  ) {
    super(message)
  }

  /** The first error of a form field, if the server gave one. */
  field(name: string): string | null {
    return this.errors?.[name]?.[0] ?? null
  }
}

export const viewerTimezone = (): string => Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'

/** `lost` — the server no longer knows us and the page is on its way to the login. */
export const session = { lost: false }

export function toLogin() {
  if (location.pathname === '/login') return
  session.lost = true
  location.assign('/login?next=' + encodeURIComponent(location.pathname + location.search))
}

type Query = Record<string, string | number | null | undefined>

/** What an error answer carries: a message and, for a form, the errors of its fields. */
export interface ApiErrorBody { message?: string; errors?: Record<string, string[]> }

/** The error part of an answer of any shape — what is not an object carries nothing. */
export function apiErrorBody(json: unknown): ApiErrorBody {
  return json !== null && typeof json === 'object' ? (json as ApiErrorBody) : {}
}

async function request<T>(method: string, path: string, body?: unknown, query?: Query): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json', Timezone: viewerTimezone() }
  const init: RequestInit = { method, headers }
  if (body instanceof FormData) {
    init.body = body
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    init.body = JSON.stringify(body)
  }

  const params = new URLSearchParams()
  for (const [key, value] of Object.entries(query ?? {})) {
    if (value !== null && value !== undefined && value !== '') params.set(key, String(value))
  }
  const url = '/admin' + path + (params.size ? '?' + params : '')

  const res = await fetch(url, init)
  const text = await res.text()
  let json: unknown = null
  try {
    json = text ? JSON.parse(text) : null
  } catch {
    json = { message: text.slice(0, 200) }
  }

  if (res.status === 401 && location.pathname !== '/login') {
    toLogin()
    await new Promise(() => {})
  }
  if (!res.ok) {
    const body = apiErrorBody(json)
    throw new ApiError(res.status, body.message || t('error.request'), body.errors ?? null)
  }
  return json as T
}

export const api = {
  get: <T>(path: string, query?: Query) => request<T>('GET', path, undefined, query),
  post: <T>(path: string, body?: unknown) => request<T>('POST', path, body),
  put: <T>(path: string, body?: unknown) => request<T>('PUT', path, body),
  patch: <T>(path: string, body?: unknown) => request<T>('PATCH', path, body),
  delete: <T>(path: string) => request<T>('DELETE', path),
}

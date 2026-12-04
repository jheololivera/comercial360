// @vitest-environment node
import { afterEach, expect, test, vi } from 'vitest'
import { proxy } from '../edge/proxy'

const env = { API_ORIGIN: 'https://api.example.test', COMERCIAL360_PROXY_KEY: 'test-only-ingress-value-1234567890123456' }

afterEach(() => vi.unstubAllGlobals())

test('el proxy conserva el origen público, el cuerpo CSRF y las dos cookies de sesión', async () => {
  const received = new Headers()
  received.append('Set-Cookie', 'XSRF-TOKEN=qa; Path=/; Secure; SameSite=Lax')
  received.append('Set-Cookie', 'comercial360_session=qa; Path=/; Secure; HttpOnly; SameSite=Lax')
  const fetch = vi.fn(async () => new Response(null, { status: 204, headers: received }))
  vi.stubGlobal('fetch', fetch)
  const request = new Request('https://app.example.test/api/auth/login', {
    method: 'POST', body: '{}',
    headers: {
      Origin: 'https://app.example.test', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': 'qa',
      'X-Comercial360-Proxy': 'injected', 'X-Comercial360-Client': '203.0.113.8',
      'CF-Connecting-IP': '203.0.113.1',
    },
  })
  const response = await proxy({ request, env })
  const [url, options] = fetch.mock.calls[0]
  expect(url.href).toBe('https://api.example.test/api/auth/login')
  expect(options.headers.get('Origin')).toBe('https://app.example.test')
  expect(options.headers.get('X-XSRF-TOKEN')).toBe('qa')
  expect(options.headers.get('X-Comercial360-Proxy')).toBe(env.COMERCIAL360_PROXY_KEY)
  expect(options.headers.get('X-Comercial360-Client')).toBe('203.0.113.1')
  expect(options.body).toBe(request.body)
  expect(response.headers.getSetCookie()).toEqual(received.getSetCookie())
  expect(response.headers.get('Cache-Control')).toBe('private, no-store')
})

test('el proxy no sigue redirecciones del backend y exige parámetros de ingreso válidos', async () => {
  const fetch = vi.fn(async () => Response.redirect('https://elsewhere.example.test/'))
  vi.stubGlobal('fetch', fetch)
  const request = new Request('https://app.example.test/sanctum/csrf-cookie')
  expect((await proxy({ request, env: {} })).status).toBe(503)
  expect((await proxy({ request, env })).status).toBe(502)
  expect(fetch).toHaveBeenCalledTimes(1)
  expect(fetch.mock.calls[0][1].redirect).toBe('manual')
})

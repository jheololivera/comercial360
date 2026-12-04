export async function proxy({ request, env }) {
  const incoming = new URL(request.url)
  let upstream
  try {
    upstream = new URL(env.API_ORIGIN)
    if (upstream.protocol !== 'https:' || upstream.username || upstream.password ||
        upstream.pathname !== '/' || upstream.search || upstream.hash ||
        typeof env.COMERCIAL360_PROXY_KEY !== 'string' || env.COMERCIAL360_PROXY_KEY.length < 32) {
      throw new Error('Configuración de ingreso inválida')
    }
  } catch {
    return errorResponse(503)
  }

  if (!(incoming.pathname.startsWith('/api/') || incoming.pathname === '/sanctum/csrf-cookie')) {
    return errorResponse(404)
  }
  upstream.pathname = incoming.pathname
  upstream.search = incoming.search

  const headers = new Headers(request.headers)
  const client = headers.get('CF-Connecting-IP')
  for (const header of ['host', 'forwarded', 'x-forwarded-for', 'x-forwarded-host', 'x-forwarded-proto', 'x-comercial360-client']) {
    headers.delete(header)
  }
  headers.set('X-Comercial360-Proxy', env.COMERCIAL360_PROXY_KEY)
  if (client) headers.set('X-Comercial360-Client', client)

  try {
    const response = await fetch(upstream, {
      method: request.method,
      headers,
      body: ['GET', 'HEAD'].includes(request.method) ? undefined : request.body,
      redirect: 'manual',
      cache: 'no-store',
    })
    if (response.status >= 300 && response.status < 400) return errorResponse(502)
    const output = new Response(response.body, response)
    output.headers.set('Cache-Control', 'private, no-store')
    output.headers.set('X-Content-Type-Options', 'nosniff')
    return output
  } catch {
    return errorResponse(502)
  }
}

function errorResponse(status) {
  return Response.json({ message: 'El servicio no está disponible.' }, { status, headers: { 'Cache-Control': 'no-store' } })
}

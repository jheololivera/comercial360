import axios from 'axios'

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/',
  timeout: 5000,
  headers: { Accept: 'application/json' },
  withCredentials: true,
  withXSRFToken: true,
})

export function watchSession(onExpired) {
  const interceptor = api.interceptors.response.use(undefined, (error) => {
    if (error.response?.status === 401) onExpired()
    return Promise.reject(error)
  })
  return () => api.interceptors.response.eject(interceptor)
}

export async function currentUser(signal) {
  try {
    const { data } = await api.get('/api/auth/me', { signal })
    return data.data
  } catch (error) {
    if (error.response?.status === 401) return null
    throw error
  }
}

export async function signIn(credentials) {
  await api.get('/sanctum/csrf-cookie')
  const { data } = await api.post('/api/auth/login', credentials)
  return data.data
}

export async function signOut() {
  await api.get('/sanctum/csrf-cookie')
  await api.post('/api/auth/logout')
}

export async function listUsers(page, signal) {
  const { data } = await api.get('/api/users', { params: { page }, signal })
  return data
}

export async function saveUser(id, fields) {
  const response = id ? await api.patch(`/api/users/${id}`, fields) : await api.post('/api/users', fields)
  return response.data.data
}

export function errorMessage(error) {
  const response = error.response
  if (response?.status === 422) {
    return Object.values(response.data.errors ?? {}).flat().join(' ') || 'Revisa los datos ingresados.'
  }
  if (response?.status === 429) return 'Demasiados intentos. Espera un minuto y vuelve a intentar.'
  if (response?.status === 419) return 'La sesión expiró. Actualiza la página y vuelve a intentar.'
  if (response?.status === 403) return 'Tu cuenta no tiene permiso para realizar esta acción.'
  const requestId = response?.headers?.['x-request-id']
  if (response?.status >= 500 && requestId) return `No se pudo completar la solicitud. Referencia ${requestId}.`
  return 'No se pudo completar la solicitud. Vuelve a intentar.'
}

export async function checkHealth(signal) {
  const { data } = await api.get('/api/health', { signal })
  if (data?.status !== 'ok') {
    throw new Error('Respuesta de salud inesperada')
  }
}

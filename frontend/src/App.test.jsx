import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import App from './App'
import { api, currentUser, listUsers, saveUser, signIn, signOut } from './api'

vi.mock('./api', () => ({
  api: { get: vi.fn() },
  currentUser: vi.fn(),
  watchSession: () => () => {},
  signIn: vi.fn(),
  signOut: vi.fn(),
  listUsers: vi.fn(),
  saveUser: vi.fn(),
  errorMessage: (error) => error.message,
}))

const admin = { id: 1, name: 'Administración', email: 'admin@example.test', role: 'ADMINISTRADOR', active: true }
const seller = { id: 2, name: 'Operador', email: 'venta@example.test', role: 'VENDEDOR', active: true }

beforeEach(() => {
  currentUser.mockResolvedValue(admin)
  api.get.mockResolvedValue({ data: null })
})

afterEach(() => {
  cleanup()
  vi.resetAllMocks()
})

function renderApp(path = '/') {
  render(<MemoryRouter initialEntries={[path]}><App /></MemoryRouter>)
}

test('muestra errores del dashboard y permite reintentar', async () => {
  api.get.mockRejectedValueOnce(new Error('Sin conexión')).mockResolvedValueOnce({ data: null })
  renderApp()
  fireEvent.click(await screen.findByRole('button', { name: 'Reintentar' }))
  expect(api.get).toHaveBeenCalledTimes(2)
})

test('el menú de escritorio se puede plegar y expandir', async () => {
  renderApp()
  fireEvent.click(await screen.findByRole('button', { name: 'Plegar menú' }))
  const toggle = screen.getByRole('button', { name: 'Expandir menú' })
  expect(toggle.getAttribute('aria-expanded')).toBe('false')
  fireEvent.click(toggle)
  expect(screen.getByRole('button', { name: 'Plegar menú' }).getAttribute('aria-expanded')).toBe('true')
})

test('protege rutas y muestra errores de credenciales antes de un inicio correcto', async () => {
  currentUser.mockResolvedValue(null)
  signIn.mockRejectedValueOnce(new Error('Correo o contraseña incorrectos.')).mockResolvedValueOnce(admin)
  renderApp('/usuarios')

  await screen.findByRole('heading', { name: 'Iniciar sesión' })
  fireEvent.change(screen.getByLabelText('Correo electrónico'), { target: { value: admin.email } })
  fireEvent.change(screen.getByLabelText('Contraseña'), { target: { value: 'test-only-password' } })
  fireEvent.click(screen.getByRole('button', { name: 'Ingresar' }))
  expect((await screen.findByRole('alert')).textContent).toContain('Correo o contraseña incorrectos.')
  fireEvent.click(screen.getByRole('button', { name: 'Ingresar' }))

  await screen.findByRole('heading', { name: 'Inicio' })
  expect(screen.getByRole('link', { name: 'Usuarios' })).toBeTruthy()
  expect(signIn).toHaveBeenCalledWith({ email: admin.email, password: 'test-only-password' })
})

test('el vendedor carece del menú y la ruta de usuarios', async () => {
  currentUser.mockResolvedValue(seller)
  renderApp('/usuarios')
  await screen.findByRole('heading', { name: 'Inicio' })
  expect(screen.queryByRole('link', { name: 'Usuarios' })).toBeNull()
  expect(listUsers).not.toHaveBeenCalled()
})

test('el vendedor no accede a reportes por enlace directo', async () => {
  currentUser.mockResolvedValue(seller)
  renderApp('/reportes/rentabilidad')
  await screen.findByRole('heading', { name: 'Inicio' })
  expect(screen.queryByRole('link', { name: 'Reportes' })).toBeNull()
  expect(api.get).toHaveBeenCalledWith('/api/dashboard/operativo', expect.anything())
  expect(api.get).not.toHaveBeenCalledWith('/api/reportes/rentabilidad', expect.anything())
})

test('el administrador puede actualizar el estado de un usuario', async () => {
  listUsers.mockResolvedValue({ data: [seller], meta: { last_page: 1 } })
  saveUser.mockResolvedValue({ ...seller, active: false })
  renderApp('/usuarios')
  fireEvent.click(await screen.findByRole('button', { name: 'Editar a Operador' }))
  fireEvent.change(screen.getByLabelText('Estado'), { target: { value: 'false' } })
  fireEvent.click(screen.getByRole('button', { name: 'Guardar usuario' }))
  await screen.findByText('Usuario guardado.')
  expect(saveUser).toHaveBeenCalledWith(seller.id, {
    name: seller.name, email: seller.email, role: seller.role, active: false,
  })
})

test('cierra sesión y vuelve al formulario de ingreso', async () => {
  signOut.mockResolvedValue()
  renderApp()
  fireEvent.click(await screen.findByRole('button', { name: 'Cerrar sesión' }))
  await screen.findByRole('heading', { name: 'Iniciar sesión' })
  expect(signOut).toHaveBeenCalledOnce()
})

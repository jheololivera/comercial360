import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, expect, test, vi } from 'vitest'
import Auditoria from './Auditoria'
import { api } from './api'

vi.mock('./api', () => ({ api: { get: vi.fn() }, errorMessage: (error) => error.message }))

afterEach(() => {
  cleanup()
  vi.resetAllMocks()
})

test('filtra y pagina eventos con referencia y cambios visibles', async () => {
  api.get.mockResolvedValue({ data: {
    periodo: { desde: '2026-12-01', hasta: '2026-12-04' },
    filas: { current_page: 1, last_page: 2, data: [{
      id: 1, fecha: '2026-12-04T04:00:00Z', usuario_id: 5, usuario: 'Operador', modulo: 'ventas', accion: 'VENTA_ANULADA',
      entidad: 'venta', entidad_id: '9', solicitud_id: 'qa-solicitud', antes: { estado: 'CONFIRMADA' }, despues: { estado: 'ANULADA' },
    }] },
  } })
  render(<Auditoria />)
  fireEvent.click(await screen.findByText('Ver cambio'))
  expect(screen.getByText('Solicitud qa-solicitud')).toBeTruthy()
  expect(screen.getByText(/"estado": "ANULADA"/)).toBeTruthy()
  fireEvent.change(screen.getByLabelText('Módulo'), { target: { value: 'ventas' } })
  fireEvent.change(screen.getByLabelText('ID de usuario'), { target: { value: '5' } })
  fireEvent.click(screen.getByRole('button', { name: 'Aplicar filtros' }))
  await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/api/auditoria', expect.objectContaining({
    params: { modulo: 'ventas', usuario_id: '5' },
  })))
  fireEvent.click(await screen.findByRole('button', { name: 'Siguiente' }))
  await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/api/auditoria', expect.objectContaining({
    params: { modulo: 'ventas', usuario_id: '5', page: 2 },
  })))
})

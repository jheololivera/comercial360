import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import PuntoVenta from './PuntoVenta'
import Ventas from './Ventas'
import { api } from './api'
import { findBarcode, listProducts } from './catalogApi'

vi.mock('./api', () => ({ api: { get: vi.fn(), post: vi.fn() }, errorMessage: (error) => error.message }))
vi.mock('./catalogApi', () => ({ findBarcode: vi.fn(), getProduct: vi.fn(), listProducts: vi.fn() }))

const item = { id: 1, sku: 'CAB', nombre: 'Cable', stock_actual: 3, activo: true, requiere_serie: false, precio_venta: '100.00', precio_minimo: '80.00' }
const sale = {
  id: 1, numero: 'V-00000001', estado: 'CONFIRMADA', moneda: 'BOB', fecha: '2026-12-04T02:00:00Z',
  cliente: { nombre: 'Consumidor final' }, vendedor: 'Persona de prueba', total: '90.00',
  pago: { metodo: 'EFECTIVO', cambio: '10.00' },
  lineas: [{ sku: 'CAB', nombre: 'Cable', cantidad: 1, precio_unitario: '90.00', subtotal: '90.00', series: [] }],
}

beforeEach(() => {
  api.get.mockImplementation(async (path) => {
    if (path === '/api/negocio/moneda') return { data: { moneda: 'BOB' } }
    if (path === '/api/ventas/1') return { data: { data: sale } }
    if (path === '/api/ventas') return { data: { data: [sale], meta: { last_page: 1 } } }
    return { data: { data: [] } }
  })
  findBarcode.mockResolvedValue(item)
  listProducts.mockResolvedValue({ data: [item] })
})
afterEach(() => { cleanup(); sessionStorage.clear(); vi.resetAllMocks() })

function page(component) {
  render(<MemoryRouter>{component}</MemoryRouter>)
}

async function scanItem() {
  const input = screen.getByLabelText('Código comercial')
  fireEvent.change(input, { target: { value: '00012' } })
  fireEvent.keyDown(input, { key: 'Enter' })
  await screen.findByText('Cable · CAB')
}

test('efectivo calcula cambio, envía precio negociado y permite una nueva venta', async () => {
  api.post.mockResolvedValue({ data: { data: sale } })
  page(<PuntoVenta />)
  await scanItem()
  fireEvent.change(screen.getByLabelText('Precio negociado'), { target: { value: '79.99' } })
  fireEvent.change(screen.getByLabelText('Efectivo recibido'), { target: { value: '100.00' } })
  expect(screen.getByRole('button', { name: 'Confirmar venta' }).disabled).toBe(true)
  fireEvent.change(screen.getByLabelText('Precio negociado'), { target: { value: '90.00' } })
  await screen.findByText('Cambio BOB 10.00')
  fireEvent.click(screen.getByRole('button', { name: 'Confirmar venta' }))
  await screen.findByRole('heading', { name: 'Venta registrada' })
  expect(findBarcode).toHaveBeenCalledWith('00012')
  expect(api.post).toHaveBeenCalledWith('/api/ventas', expect.objectContaining({
    cliente_id: null, pago: { metodo: 'EFECTIVO', recibido: '100.00' },
    lineas: [{ producto_id: 1, cantidad: 1, precio_unitario: '90.00', series: [] }],
  }))
  fireEvent.click(screen.getByRole('button', { name: 'Nueva venta' }))
  await screen.findByText('Agrega un producto para comenzar.')
})

test('QR exige confirmación y reenvía la misma clave si falla la conexión', async () => {
  api.post.mockRejectedValueOnce(new Error('Sin conexión')).mockResolvedValueOnce({ data: { data: sale } })
  page(<PuntoVenta />)
  await scanItem()
  fireEvent.change(screen.getByLabelText('Método'), { target: { value: 'QR' } })
  expect(screen.getByRole('button', { name: 'Confirmar venta' }).disabled).toBe(true)
  fireEvent.click(screen.getByLabelText('Confirmo que recibí el pago QR'))
  fireEvent.click(screen.getByRole('button', { name: 'Confirmar venta' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Reintentar confirmación' }))
  await screen.findByRole('heading', { name: 'Venta registrada' })
  expect(api.post.mock.calls[0][1]).toEqual(api.post.mock.calls[1][1])
  expect(api.post.mock.calls[0][1].pago).toMatchObject({ metodo: 'QR', confirmado: true })
})

test('el cliente creado desde el punto de venta se selecciona sin perder el carrito', async () => {
  api.post.mockResolvedValueOnce({ data: { data: { id: 9, nombre: 'Cliente nuevo' } } })
  page(<PuntoVenta />)
  await scanItem()
  fireEvent.click(screen.getByRole('button', { name: 'Nuevo cliente' }))
  fireEvent.change(screen.getByLabelText('Nombre o razón social'), { target: { value: 'Cliente nuevo' } })
  fireEvent.click(screen.getByRole('button', { name: 'Guardar cliente' }))
  await screen.findByText('Cliente nuevo')
  expect(screen.getByText('Cable · CAB')).toBeTruthy()
})

test('al recargar, una confirmación pendiente se reintenta con los datos originales', async () => {
  const payload = { clave: 'clave-persistida', lineas: [{ producto_id: 1, cantidad: 1, precio_unitario: '90.00' }],
    pago: { metodo: 'EFECTIVO', recibido: '100.00' } }
  const key = 'comercial360.venta-pendiente.42'
  sessionStorage.setItem(key, JSON.stringify(payload))
  api.post.mockResolvedValue({ data: { data: sale } })
  page(<PuntoVenta userId={42} />)
  fireEvent.click(screen.getByRole('button', { name: 'Reintentar confirmación' }))
  await screen.findByRole('heading', { name: 'Venta registrada' })
  expect(api.post).toHaveBeenCalledExactlyOnceWith('/api/ventas', payload)
  expect(sessionStorage.getItem(key)).toBeNull()
})

test('el vendedor ve la nota y no recibe controles financieros', async () => {
  page(<Ventas isAdmin={false} />)
  fireEvent.click(await screen.findByRole('button', { name: 'Ver venta' }))
  await screen.findByRole('button', { name: 'Ver nota' })
  expect(screen.queryByText('Costo histórico')).toBeNull()
  expect(screen.queryByRole('button', { name: 'Anular venta' })).toBeNull()
})

test('el administrador debe confirmar la anulación con un motivo', async () => {
  api.post.mockResolvedValue({ data: { data: { ...sale, estado: 'ANULADA', importe_revertido: '90.00' } } })
  page(<Ventas isAdmin />)
  fireEvent.click(await screen.findByRole('button', { name: 'Ver venta' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Anular venta' }))
  expect(api.post).not.toHaveBeenCalled()
  fireEvent.change(screen.getByLabelText('Motivo de anulación'), { target: { value: 'Error de registro' } })
  fireEvent.click(screen.getByRole('button', { name: 'Confirmar anulación' }))
  await waitFor(() => expect(api.post).toHaveBeenCalledWith('/api/ventas/1/anular', { motivo: 'Error de registro', confirmar: true }))
  await screen.findByRole('button', { name: 'Registrar reembolso efectuado' })
})

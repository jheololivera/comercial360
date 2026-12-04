import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import Inventory from './Inventory'
import StockPurchases from './StockPurchases'
import Suppliers from './Suppliers'
import { api } from './api'
import { findBarcode, listProducts } from './catalogApi'

vi.mock('./api', () => ({
  api: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() },
  errorMessage: (error) => error.message,
}))
vi.mock('./catalogApi', () => ({ findBarcode: vi.fn(), listProducts: vi.fn() }))

const product = {
  id: 2, sku: 'REP-2', nombre: 'Repuesto', activo: true, requiere_serie: false, modelo: 'M2',
  categoria: { nombre: 'Piezas' }, marca: { nombre: 'Dos' }, stock_actual: 2, stock_minimo: 3,
}
const receipt = {
  id: 9, fecha: '2026-12-03', proveedor_id: 1, proveedor: 'Proveedor Uno', estado: 'BORRADOR', editable: true,
  lineas: [{ producto_id: 2, cantidad: 2, nombre: 'Repuesto', sku: 'REP-2', series: [] }],
}

beforeEach(() => {
  api.get.mockImplementation(async (path) => {
    if (path === '/api/proveedores/opciones' || path === '/api/proveedores') return { data: { data: [{ id: 1, nombre: 'Proveedor Uno' }] } }
    if (path === '/api/inventario/valoracion') return { data: { valor: '20.00' } }
    if (path === '/api/compras/9') return { data: { data: { ...receipt, total: '20.00' } } }
    return { data: { data: [receipt], meta: { last_page: 1 } } }
  })
  findBarcode.mockResolvedValue(product)
  listProducts.mockResolvedValue({ data: [product], meta: { last_page: 1 } })
})
afterEach(() => { cleanup(); vi.resetAllMocks() })

function renderPage(element) {
  return render(<MemoryRouter>{element}</MemoryRouter>)
}

test('el vendedor registra lecturas sucesivas y guarda un borrador sin costos', async () => {
  api.post.mockResolvedValue({ data: { data: receipt } })
  renderPage(<StockPurchases isAdmin={false} />)
  await screen.findByText('Proveedor Uno')
  fireEvent.click(screen.getByRole('button', { name: 'Nueva recepción' }))
  fireEvent.change(screen.getByLabelText('Proveedor'), { target: { value: '1' } })
  for (const quantity of [1, 2]) {
    const input = screen.getByLabelText('Código comercial')
    fireEvent.change(input, { target: { value: '0002' } })
    fireEvent.keyDown(input, { key: 'Enter' })
    await waitFor(() => expect(screen.getByLabelText('Cantidad').value).toBe(String(quantity)))
  }
  expect(findBarcode).toHaveBeenCalledTimes(2)
  expect(screen.queryByLabelText('Costo unitario (BOB)')).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'Guardar borrador' }))
  await screen.findByText('Registro #9 · BORRADOR')
  expect(api.post.mock.lastCall[1].lineas).toEqual([{ producto_id: 2, cantidad: 2, series: [] }])
  expect(screen.queryByRole('button', { name: 'Confirmar compra' })).toBeNull()
})

test('el administrador debe confirmar explícitamente el registro de entradas', async () => {
  api.post.mockResolvedValue({ data: { data: { ...receipt, estado: 'CONFIRMADA', editable: false, total: '20.00' } } })
  renderPage(<StockPurchases isAdmin />)
  fireEvent.click(await screen.findByRole('button', { name: 'Ver detalle' }))
  fireEvent.click(await screen.findByRole('button', { name: 'Confirmar compra' }))
  expect(api.post).not.toHaveBeenCalled()
  fireEvent.click(screen.getByRole('button', { name: 'Registrar entrada' }))
  await screen.findByText('Registro #9 · CONFIRMADA')
  expect(api.post).toHaveBeenCalledWith('/api/compras/9/confirmar', {})
})

test('muestra disponibilidad y restringe acciones financieras al administrador', async () => {
  renderPage(<Inventory isAdmin={false} />)
  await screen.findByText('Stock bajo')
  expect(screen.queryByRole('button', { name: 'Inventario inicial' })).toBeNull()
  expect(screen.queryByRole('button', { name: 'Ajustes' })).toBeNull()
  expect(api.get).not.toHaveBeenCalled()
})

test('un ajuste de salida exige motivo y omite costo de adquisición', async () => {
  api.post.mockResolvedValue({})
  renderPage(<Inventory isAdmin />)
  fireEvent.click(screen.getByRole('button', { name: 'Ajustes' }))
  fireEvent.change(screen.getByLabelText('Tipo de ajuste'), { target: { value: 'AJUSTE_SALIDA' } })
  fireEvent.change(screen.getByLabelText('Motivo'), { target: { value: 'Daño' } })
  fireEvent.change(screen.getByLabelText('Código comercial'), { target: { value: '0002' } })
  fireEvent.click(screen.getByRole('button', { name: 'Agregar código' }))
  await screen.findByLabelText('Cantidad')
  fireEvent.click(screen.getByRole('button', { name: 'Confirmar ajuste' }))
  await screen.findByText('Ajuste registrado.')
  expect(api.post).toHaveBeenCalledWith('/api/inventario/ajustes', {
    tipo: 'AJUSTE_SALIDA', motivo: 'Daño', lineas: [{ producto_id: 2, cantidad: 1, series: [] }],
  })
})

test('el inventario XLSX pide confirmación después de la vista previa', async () => {
  api.post.mockResolvedValueOnce({ data: { digest: 'digest', filas: [{ fila: 2, sku: 'REP-2', cantidad: 1, errores: [] }] } })
    .mockResolvedValueOnce({ data: { importados: 1 } })
  renderPage(<Inventory isAdmin />)
  fireEvent.click(screen.getByRole('button', { name: 'Inventario inicial' }))
  const file = new File(['xlsx'], 'conteo.xlsx')
  fireEvent.change(screen.getByLabelText('Archivo XLSX'), { target: { files: [file] } })
  fireEvent.click(screen.getByRole('button', { name: 'Ver vista previa' }))
  const confirm = await screen.findByRole('button', { name: 'Confirmar importación' })
  expect(api.post).toHaveBeenCalledTimes(1)
  fireEvent.click(confirm)
  await screen.findByText('Filas de inventario registradas: 1.')
  expect(api.post.mock.lastCall[1].get('confirmar')).toBe('1')
})

test('permite guardar un proveedor desde el formulario', async () => {
  api.post.mockResolvedValue({})
  renderPage(<Suppliers />)
  await screen.findByText('Proveedor Uno')
  fireEvent.click(screen.getByRole('button', { name: 'Nuevo proveedor' }))
  fireEvent.change(screen.getByLabelText('Nombre comercial'), { target: { value: 'Proveedor Dos' } })
  fireEvent.click(screen.getByRole('button', { name: 'Guardar proveedor' }))
  await waitFor(() => expect(api.post).toHaveBeenCalledWith('/api/proveedores', expect.objectContaining({
    nombre: 'Proveedor Dos', activo: true,
  })))
})

import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, expect, test, vi } from 'vitest'
import Dashboard from './Dashboard'
import GraficoReporte from './GraficoReporte'
import Reportes from './Reportes'
import Ventas from './Ventas'
import { api } from './api'

vi.mock('./api', () => ({ api: { get: vi.fn() }, errorMessage: (error) => error.message }))

const period = { desde: '2026-12-04', hasta: '2026-12-04' }
const inventory = { disponibles: 2, bajos: 1, agotados: 0 }
const metrics = { ingresos: 0, ganancia: 0, costo: 0, margen: null, ventas: 0, cantidad: 0, ticket: 0, anuladas: 0 }
const emptyChartData = { evolucion: [], categorias: [], productos: [], ganancias: [], vendedores: [] }
const sale = { id: 7, numero: 'V-00000007', fecha: '2026-12-04T05:00:00Z', total: '90.25', estado: 'CONFIRMADA', cliente: 'Consumidor final', vendedor: 'Vendedor uno', metodo: 'QR' }

afterEach(() => {
  cleanup()
  vi.restoreAllMocks()
  api.get.mockReset()
})

test('filtra el dashboard y distingue el inventario actual en un período sin ventas', async () => {
  api.get.mockResolvedValue({ data: {
    periodo: period, indicadores: metrics, inventario: { ...inventory, valor: '54.00' },
    cobros: { reembolsos: 0, pendientes: 0, metodos: [] },
    anterior: { periodo: period, indicadores: metrics }, graficos: emptyChartData,
  } })
  render(<MemoryRouter><Dashboard isAdmin /></MemoryRouter>)
  await screen.findByRole('heading', { name: 'Inventario actual' })
  await screen.findByRole('heading', { name: 'Ventas por categoría' }, {}, { timeout: 5000 })
  expect(screen.getAllByText('Sin datos para el período.')).toHaveLength(7)
  expect(screen.getByText('No aplicable')).toBeTruthy()
  fireEvent.change(screen.getByLabelText('Período'), { target: { value: 'personalizado' } })
  fireEvent.change(screen.getByLabelText('Desde'), { target: { value: period.desde } })
  fireEvent.change(screen.getByLabelText('Hasta'), { target: { value: period.hasta } })
  fireEvent.click(screen.getByRole('button', { name: 'Aplicar filtros' }))
  await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/api/dashboard', expect.objectContaining({
    params: { periodo: 'personalizado', ...period },
  })))
})

test('presenta los valores reales del gráfico de evolución en una tabla accesible', () => {
  render(<GraficoReporte title="Evolución" rows={[{ nombre: '2026-12-04', ingresos: '90.25', ganancia: '-5.00' }]}
    series={[[ 'ingresos', 'Ingresos' ], [ 'ganancia', 'Ganancia bruta' ]]} format={(value) => `BOB ${value}`} line />)
  expect(screen.getByText('Ver valores del gráfico')).toBeTruthy()
  expect(screen.getByText('BOB 90.25')).toBeTruthy()
  expect(screen.getByText('BOB -5.00')).toBeTruthy()
})

test('muestra accesos y operaciones propias sin indicadores financieros para el vendedor', async () => {
  api.get.mockResolvedValue({ data: {
    periodo: period, indicadores: { total: '90.25', ventas: 1, cantidad: 2, ticket: '90.25' },
    inventario: inventory, alertas: [{ sku: '0010', nombre: 'Cable', stock_actual: 1, stock_minimo: 2 }], ultimas: [sale],
  } })
  render(<MemoryRouter><Dashboard isAdmin={false} /></MemoryRouter>)
  expect((await screen.findByRole('link', { name: sale.numero })).getAttribute('href')).toBe('/ventas?venta=7')
  expect(screen.getByRole('link', { name: 'Nueva venta' }).getAttribute('href')).toBe('/punto-de-venta')
  expect(screen.getByRole('link', { name: 'Consultar inventario' }).getAttribute('href')).toBe('/inventario')
  expect(screen.queryByText('Ganancia bruta')).toBeNull()
  expect(screen.queryByText('Valor del inventario')).toBeNull()
  expect(screen.getByText('Cable')).toBeTruthy()
  expect(api.get).toHaveBeenCalledWith('/api/dashboard/operativo', expect.anything())
})

test('conserva filtros al paginar y exportar, y permite abrir el detalle de venta', async () => {
  const create = vi.fn(() => 'blob:reporte')
  const revoke = vi.fn()
  vi.stubGlobal('URL', Object.assign(class extends URL {}, { createObjectURL: create, revokeObjectURL: revoke }))
  const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
  api.get.mockImplementation(async (path, options = {}) => {
    if (path.startsWith('/api/catalogo/')) return { data: { data: [] } }
    if (path.endsWith('/exportacion/csv')) return { data: new Blob(['csv']) }
    if (path === '/api/ventas/7') return { data: { data: {
      ...sale, cliente: { nombre: sale.cliente }, pago: { metodo: 'QR', cambio: null }, moneda: 'BOB', lineas: [], ganancia_bruta: '10.00',
    } } }
    if (path === '/api/ventas') return { data: { data: [], meta: { last_page: 1 } } }
    const page = options.params.page ?? 1
    return { data: { periodo: period, totales: { ventas: 1, cantidad: 1, subtotal: '100', descuento: '9.75', total: '90.25', ticket: '90.25' },
      filas: { data: [sale], current_page: page, last_page: 2 } } }
  })
  try {
    render(<MemoryRouter initialEntries={['/reportes/ventas']}><Routes>
      <Route path="/reportes/:tipo" element={<Reportes />} />
      <Route path="/ventas" element={<Ventas isAdmin />} />
    </Routes></MemoryRouter>)
    await screen.findByText(sale.numero)
    fireEvent.change(screen.getByLabelText('Producto o SKU'), { target: { value: '0010' } })
    fireEvent.change(screen.getByLabelText('Método de pago'), { target: { value: 'QR' } })
    fireEvent.click(screen.getByRole('button', { name: 'Aplicar filtros' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Siguiente' }))
    await screen.findByText('Página 2 de 2')
    fireEvent.click(screen.getByRole('button', { name: 'Exportar CSV' }))
    await waitFor(() => expect(click).toHaveBeenCalledOnce())
    expect(api.get).toHaveBeenCalledWith('/api/reportes/ventas/exportacion/csv', expect.objectContaining({
      params: { periodo: 'mes', producto: '0010', metodo: 'QR', page: 2 }, responseType: 'blob',
    }))
    fireEvent.click(screen.getByRole('link', { name: sale.numero }))
    await screen.findByRole('button', { name: 'Volver al historial' })
    expect(api.get).toHaveBeenCalledWith('/api/ventas/7', expect.anything())
  } finally {
    vi.unstubAllGlobals()
  }
})

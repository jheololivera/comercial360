import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import Products from './Products'
import Taxonomy from './Taxonomy'
import { catalogUpload, findBarcode, listLabels, listProducts, saveLabel, saveProduct } from './catalogApi'

vi.mock('./catalogApi', () => ({
  listLabels: vi.fn(),
  listProducts: vi.fn(),
  findBarcode: vi.fn(),
  saveProduct: vi.fn(),
  catalogUpload: vi.fn(),
  saveLabel: vi.fn(),
}))

const product = {
  id: 5, sku: 'ABC-05', nombre: 'Amplificador', modelo: 'X10', precio_venta: '500.00',
  precio_minimo: '450.00', costo_promedio: '250.000000', stock_actual: 0, stock_minimo: 1,
  marca: { id: 2, nombre: 'Lambda' }, categoria: { id: 1, nombre: 'Audio' },
  activo: true, codigos: [], caracteristicas: {},
}

beforeEach(() => {
  listLabels.mockImplementation(async (kind) => kind === 'categorias' ? [product.categoria] : [product.marca])
  listProducts.mockResolvedValue({ data: [product], meta: { last_page: 2 } })
})

afterEach(() => {
  cleanup()
  vi.resetAllMocks()
})

test('busca por modelo, filtra disponibilidad y pagina', async () => {
  render(<Products isAdmin={false} />)
  await screen.findByText('Amplificador')
  fireEvent.change(screen.getByLabelText(/Buscar por nombre/), { target: { value: 'X10' } })
  fireEvent.click(screen.getByRole('button', { name: 'Buscar' }))
  await screen.findByText('Amplificador')
  fireEvent.change(screen.getByLabelText('Disponibilidad'), { target: { value: 'agotado' } })
  await screen.findByText('Amplificador')
  fireEvent.click(screen.getByRole('button', { name: 'Siguiente' }))
  await screen.findByText('Página 2 de 2')
  expect(listProducts.mock.lastCall[0]).toEqual({ q: 'X10', disponibilidad: 'agotado', page: 2 })
  expect(screen.queryByText('Nuevo producto')).toBeNull()
})

test('permite buscar un código con ceros iniciales desde el campo manual del escáner', async () => {
  findBarcode.mockResolvedValue(product)
  render(<Products isAdmin={false} />)
  await screen.findByText('Amplificador')
  fireEvent.click(screen.getByRole('button', { name: 'Escanear código' }))
  fireEvent.change(screen.getByLabelText('Código manual o lector USB'), { target: { value: '00012' } })
  fireEvent.click(screen.getByRole('button', { name: 'Usar código' }))
  await screen.findByRole('heading', { name: 'Amplificador' })
  expect(findBarcode).toHaveBeenCalledExactlyOnceWith('00012')
  expect(screen.queryByText('Costo promedio')).toBeNull()
  expect(screen.queryByRole('button', { name: 'Editar producto' })).toBeNull()
})

test('el administrador crea un producto sin enviar stock ni costos', async () => {
  saveProduct.mockResolvedValue(product)
  render(<Products isAdmin />)
  await screen.findByText('Amplificador')
  fireEvent.click(screen.getByRole('button', { name: 'Nuevo producto' }))
  fireEvent.change(screen.getByLabelText('SKU'), { target: { value: product.sku } })
  fireEvent.change(screen.getByLabelText('Nombre comercial'), { target: { value: product.nombre } })
  fireEvent.change(screen.getByLabelText('Categoría'), { target: { value: '1' } })
  fireEvent.change(screen.getByLabelText('Marca'), { target: { value: '2' } })
  fireEvent.change(screen.getByLabelText('Precio de venta (BOB)'), { target: { value: '500.00' } })
  fireEvent.change(screen.getByLabelText('Precio mínimo (BOB)'), { target: { value: '450.00' } })
  fireEvent.click(screen.getByRole('button', { name: 'Guardar producto' }))
  await screen.findByRole('heading', { name: 'Amplificador' })
  expect(saveProduct.mock.lastCall[1]).toMatchObject({ sku: product.sku, activo: true, precio_venta: '500.00' })
  expect(saveProduct.mock.lastCall[1]).not.toHaveProperty('stock_actual')
  expect(saveProduct.mock.lastCall[1]).not.toHaveProperty('costo_promedio')
})

test('la importación solo se ejecuta con confirmación tras la vista previa', async () => {
  catalogUpload.mockResolvedValueOnce({ digest: 'digest', filas: [{ fila: 2, sku: 'ABC', nombre: 'Equipo', errores: [] }] })
    .mockResolvedValueOnce({ importados: 1 })
  render(<Products isAdmin />)
  fireEvent.click(screen.getByRole('button', { name: 'Importar / exportar' }))
  const file = new File(['csv'], 'productos.csv', { type: 'text/csv' })
  fireEvent.change(screen.getByLabelText('Archivo XLSX o CSV'), { target: { files: [file] } })
  fireEvent.click(screen.getByRole('button', { name: 'Ver vista previa' }))
  const confirm = await screen.findByRole('button', { name: 'Confirmar importación de 1 productos' })
  expect(catalogUpload).toHaveBeenCalledExactlyOnceWith(file, undefined)
  fireEvent.click(confirm)
  await screen.findByText('Productos importados: 1.')
  expect(catalogUpload).toHaveBeenLastCalledWith(file, 'digest')
})

test('permite registrar una categoría', async () => {
  saveLabel.mockResolvedValue({ id: 3, nombre: 'Iluminación' })
  render(<Taxonomy type="categorias" />)
  await screen.findByText('Audio')
  fireEvent.click(screen.getByRole('button', { name: 'Nueva categoría' }))
  fireEvent.change(screen.getByLabelText('Nombre'), { target: { value: 'Iluminación' } })
  fireEvent.click(screen.getByRole('button', { name: 'Guardar' }))
  await waitFor(() => expect(saveLabel).toHaveBeenCalledWith('categorias', undefined, { nombre: 'Iluminación', descripcion: '', activo: true }))
})

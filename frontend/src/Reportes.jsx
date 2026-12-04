import { lazy, Suspense, useState } from 'react'
import { Link, NavLink, Navigate, useParams } from 'react-router'
import { api, errorMessage } from './api'
import { bob, dateTime, EstadoReporte, Filtro, FiltrosReporte, Indicadores, percent, PeriodoVisible, TablaReporte, useReporte } from './ReportesUI'

const Grafico = lazy(() => import('./GraficoReporte'))
const sections = [['ventas', 'Ventas'], ['rentabilidad', 'Rentabilidad'], ['inventario', 'Inventario'], ['compras', 'Compras'], ['cobros', 'Cobros y reembolsos']]
const money = (key, label) => [key, label, bob]
const salesMetrics = [
  ['ventas', 'Operaciones'], ['cantidad', 'Unidades'], money('subtotal', 'Subtotal'),
  money('descuento', 'Descuento'), money('total', 'Total de operaciones'), money('ticket', 'Ticket promedio'),
]
const profit = [
  ['cantidad', 'Unidades netas'], money('ingresos', 'Ingresos netos'), money('costo', 'Costo histórico'),
  money('ganancia', 'Ganancia bruta'), ['margen', 'Margen bruto', percent],
]
const salesColumns = [
  ['numero', 'Nota', (value, row) => <Link to={`/ventas?venta=${row.id}`}>{value}</Link>],
  ['fecha', 'Fecha', dateTime], ['vendedor', 'Vendedor'], ['cliente', 'Cliente'], ['metodo', 'Pago'], ['estado', 'Estado'],
  ['cantidad', 'Unidades'], money('descuento', 'Descuento'), money('total', 'Total'),
]
const inventoryColumns = [
  ['sku', 'SKU'], ['nombre', 'Producto'], ['stock_actual', 'Stock actual'], ['stock_minimo', 'Stock mínimo'],
  money('valor', 'Valor actual'), ['entradas', 'Entradas'], ['salidas', 'Salidas'], ['vendidos', 'Unidades vendidas'],
]
const purchaseTables = {
  filas: ['Productos adquiridos', [
    ['id', 'Compra'], ['fecha', 'Fecha'], ['proveedor', 'Proveedor'], ['producto', 'Producto'], ['estado', 'Estado'],
    ['cantidad', 'Cantidad'], money('costo_unitario', 'Costo histórico unitario'), money('subtotal', 'Subtotal'),
  ]],
  proveedores: ['Compras confirmadas por proveedor', [['nombre', 'Proveedor'], ['compras', 'Compras'], money('total', 'Total')]],
  cancelaciones: ['Compras anuladas en el período', [
    ['id', 'Compra'], ['fecha', 'Fecha de compra'], ['anulado_en', 'Fecha de anulación', dateTime],
    ['proveedor', 'Proveedor'], money('total', 'Importe original'),
  ]],
}

export default function Reportes() {
  const { tipo } = useParams()
  if (!tipo) return <Navigate to="/reportes/ventas" replace />
  const section = sections.find(([name]) => name === tipo)
  return <>
    <h1 className="mb-3">Reportes comerciales</h1>
    <nav className="nav nav-pills gap-1 mb-3" aria-label="Reportes">
      {sections.map(([name, label]) => <NavLink to={`/reportes/${name}`} className="nav-link" key={name}>{label}</NavLink>)}
    </nav>
    {section ? <Reporte key={tipo} type={tipo} label={section[1]} /> : <p>Selecciona un reporte disponible.</p>}
  </>
}

function Reporte({ type, label }) {
  const [filters, setFilters] = useState({ periodo: 'mes' })
  const [busy, setBusy] = useState(false)
  const [downloadError, setDownloadError] = useState('')
  const [purchaseTable, setPurchaseTable] = useState('filas')
  const path = `/api/reportes/${type}`
  const state = useReporte(path, filters)
  const data = state.data
  const formats = type === 'ventas' ? ['xlsx', 'csv', 'pdf'] : type === 'inventario' ? ['xlsx', 'csv'] : []

  async function download(format) {
    setBusy(true)
    setDownloadError('')
    try {
      const { data: file } = await api.get(`${path}/exportacion/${format}`, { params: filters, responseType: 'blob' })
      const url = URL.createObjectURL(file)
      const link = document.createElement('a')
      link.href = url
      link.download = `reporte-${type}.${format}`
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (error) {
      setDownloadError(errorMessage(error))
    } finally {
      setBusy(false)
    }
  }

  const page = (page) => setFilters((old) => ({ ...old, page }))
  const [tableTitle, tableFields] = purchaseTables[purchaseTable]
  return <>
    <h2 className="h5 mb-3">{label}</h2>
    <FiltrosReporte initial="mes" onApply={(params) => { setFilters(params); setDownloadError('') }}>
      {type === 'ventas' && <FiltrosVentas />}
      {type === 'rentabilidad' && <Filtro name="grupo" label="Agrupar por" options={[
        ['producto', 'Producto'], ['categoria', 'Categoría'], ['marca', 'Marca'], ['vendedor', 'Vendedor'],
        ['periodo', 'Día'], ['venta', 'Ventas con pérdida bruta'],
      ]} />}
      {type === 'inventario' && <Filtro name="disponibilidad" label="Productos" options={[
        ['', 'Todos'], ['bajo', 'Stock bajo'], ['agotado', 'Agotados'], ['rotacion', 'Mayor rotación'], ['sin_ventas', 'Sin ventas en el período'],
      ]} />}
    </FiltrosReporte>
    {downloadError && <p className="alert alert-danger" role="alert">{downloadError}</p>}
    {!data ? <EstadoReporte state={state} /> : <>
      <div className="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-3">
        <PeriodoVisible period={data.periodo} />
        {!!formats.length && <div className="d-flex flex-wrap gap-2">
          {formats.map((format) => <button key={format} className="btn btn-sm btn-outline-primary" disabled={busy} onClick={() => download(format)}>
            Exportar {format.toUpperCase()}
          </button>)}
        </div>}
      </div>
      {type === 'ventas' && <>
        <p className="small text-body-secondary">Operaciones en BOB. Las ventas anuladas se muestran con sus importes originales.</p>
        <Indicadores data={data.totales} fields={salesMetrics} />
        <TablaReporte title="Operaciones" rows={data.filas} fields={salesColumns} onPage={page} />
      </>}
      {type === 'rentabilidad' && <>
        <Indicadores data={data.totales} fields={profit} />
        <TablaReporte title={filters.grupo === 'venta' ? 'Ventas con pérdida bruta' : 'Rentabilidad por grupo'} rows={data.filas}
          fields={[[ 'nombre', filters.grupo === 'venta' ? 'Nota' : 'Grupo', filters.grupo === 'venta'
            ? (value, row) => <Link to={`/ventas?venta=${row.id}`}>{value}</Link> : undefined], ...profit]} onPage={page} />
      </>}
      {type === 'inventario' && <>
        <p className="small text-body-secondary">Stock y valoración a la fecha de consulta. Movimientos y rotación en el período seleccionado.</p>
        <Indicadores data={data.totales} fields={[money('valor', 'Valor actual'), ['bajos', 'Stock bajo (activos)'], ['agotados', 'Agotados (activos)']]} />
        <TablaReporte title="Existencias por producto" rows={data.filas} fields={inventoryColumns} onPage={page} />
      </>}
      {type === 'compras' && <>
        <Indicadores data={{ ...data.totales, anuladas: data.anuladas.compras, importe_anulado: data.anuladas.total }} fields={[
          ['compras', 'Compras confirmadas'], money('total', 'Mercadería comprada'), ['anuladas', 'Compras anuladas'], money('importe_anulado', 'Importe anulado'),
        ]} />
        <div className="mb-3"><Suspense fallback={<p role="status">Cargando gráfico…</p>}>
          <Grafico title="Evolución de compras confirmadas" rows={data.evolucion} series={[[ 'total', 'Compras' ]]} format={bob} />
        </Suspense></div>
        <label className="form-label">Vista de compras
          <select className="form-select" value={purchaseTable} onChange={(event) => {
            setPurchaseTable(event.target.value)
            if (filters.page > 1) page(1)
          }}>
            {Object.entries(purchaseTables).map(([key, [title]]) => <option key={key} value={key}>{title}</option>)}
          </select>
        </label>
        <TablaReporte title={tableTitle} rows={data[purchaseTable]} fields={tableFields} onPage={page} />
      </>}
      {type === 'cobros' && <>
        <p className="small text-body-secondary">Importes registrados por medio de pago. Para los pendientes se utiliza el cierre del período.</p>
        <Indicadores data={data} fields={[
          money('reembolsos', 'Reembolsos confirmados'), money('pendientes', 'Reembolsos pendientes al cierre'), money('neto', 'Cobros netos de reembolsos'),
        ]} />
        <TablaReporte title="Cobros y reembolsos por método" rows={data.metodos} fields={[
          ['metodo', 'Método'], money('cobros', 'Cobros'), money('reembolsos', 'Reembolsos confirmados'), money('neto', 'Cobros netos'),
        ]} />
      </>}
    </>}
  </>
}

function FiltrosVentas() {
  const categories = useReporte('/api/catalogo/categorias')
  const brands = useReporte('/api/catalogo/marcas')
  const options = (data) => [['', 'Todas'], ...(data?.data ?? []).map(({ id, nombre }) => [id, nombre])]
  return <>
    <Filtro name="vendedor" label="Vendedor" />
    <Filtro name="cliente" label="Cliente" />
    <Filtro name="producto" label="Producto o SKU" />
    <Filtro name="categoria_id" label="Categoría" options={options(categories.data)} />
    <Filtro name="marca_id" label="Marca" options={options(brands.data)} />
    <Filtro name="metodo" label="Método de pago" options={[[ '', 'Todos' ], ['EFECTIVO', 'Efectivo'], ['QR', 'QR']]} />
    <Filtro name="estado" label="Estado" options={[[ '', 'Todos' ], ['CONFIRMADA', 'Confirmada'], ['ANULADA', 'Anulada']]} />
    {(categories.error || brands.error) && <div className="col-12 small" role="alert">
      No se pudieron cargar todas las opciones. <button type="button" className="btn btn-link btn-sm" onClick={() => {
        if (categories.error) categories.retry()
        if (brands.error) brands.retry()
      }}>Reintentar</button>
    </div>}
  </>
}

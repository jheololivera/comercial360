import { lazy, Suspense, useState } from 'react'
import { Link } from 'react-router'
import { bob, count, dateTime, EstadoReporte, FiltrosReporte, Indicadores, percent, PeriodoVisible, TablaReporte, useReporte } from './ReportesUI'

const Grafico = lazy(() => import('./GraficoReporte'))
const inventoryFields = [['disponibles', 'Productos disponibles'], ['bajos', 'Productos con stock bajo'], ['agotados', 'Productos agotados']]
const salesFields = [['ventas', 'Ventas registradas'], ['cantidad', 'Unidades netas vendidas'], ['ticket', 'Ticket promedio', bob]]

const charts = [
  ['evolucion', 'Evolución de ingresos y ganancia bruta', [['ingresos', 'Ingresos'], ['ganancia', 'Ganancia bruta']], bob, true],
  ['categorias', 'Ventas por categoría', [['ingresos', 'Ingresos']], bob],
  ['pagos', 'Cobros por medio de pago', [['cobros', 'Importe cobrado']], bob],
  ['productos', 'Productos más vendidos', [['cantidad', 'Unidades netas']], count],
  ['ganancias', 'Productos por ganancia bruta', [['ganancia', 'Ganancia bruta']], bob],
  ['vendedores', 'Ventas por vendedor', [['ingresos', 'Ingresos']], bob],
  ['comparacion', 'Comparación con el período anterior', [['ingresos', 'Ingresos'], ['ganancia', 'Ganancia bruta']], bob],
]

export default function Dashboard({ isAdmin }) {
  const [filters, setFilters] = useState({ periodo: 'mes' })
  const state = useReporte(isAdmin ? '/api/dashboard' : '/api/dashboard/operativo', isAdmin ? filters : undefined)
  const data = state.data

  return <>
    <h1 className="mb-3">Inicio</h1>
    {isAdmin
      ? <FiltrosReporte initial="mes" onApply={setFilters} />
      : <div className="d-flex flex-wrap gap-2 mb-3">
          <Link className="btn btn-primary" to="/punto-de-venta">Nueva venta</Link>
          <Link className="btn btn-outline-primary" to="/inventario">Consultar inventario</Link>
        </div>}
    {!data ? <EstadoReporte state={state} /> : <>
      <h2 className="h5">{isAdmin ? 'Resultados del período' : 'Mis ventas de hoy'}</h2>
      <PeriodoVisible period={data.periodo} />
      <p className="text-body-secondary small">Operaciones en BOB.</p>
      {isAdmin ? <Indicadores data={{ ...data.indicadores, reembolsos: data.cobros.reembolsos, pendientes: data.cobros.pendientes }} fields={[
        ['ingresos', 'Ingresos netos por ventas', bob], ['costo', 'Costo de mercadería vendida', bob],
        ['ganancia', 'Ganancia bruta', bob], ['margen', 'Margen bruto', percent], ...salesFields,
        ['anuladas', 'Ventas anuladas'], ['reembolsos', 'Reembolsos confirmados', bob], ['pendientes', 'Reembolsos pendientes al cierre', bob],
      ]} /> : <Indicadores data={data.indicadores} fields={[
        ['total', 'Total de ventas propias', bob], salesFields[0], ['cantidad', 'Unidades vendidas'], salesFields[2],
      ]} />}
      <h2 className="h5">Inventario actual</h2>
      <Indicadores data={data.inventario} fields={isAdmin ? [...inventoryFields, ['valor', 'Valor del inventario', bob]] : inventoryFields} />
      {isAdmin ? <GraficosDashboard data={data} /> : <>
        <TablaReporte title="Alertas de stock" rows={data.alertas} fields={[
          ['sku', 'SKU'], ['nombre', 'Producto'], ['stock_actual', 'Stock actual'], ['stock_minimo', 'Stock mínimo'],
        ]} />
        <TablaReporte title="Últimas ventas propias" rows={data.ultimas} fields={[
          ['numero', 'Nota', (number, row) => <Link to={`/ventas?venta=${row.id}`}>{number}</Link>],
          ['fecha', 'Fecha', dateTime], ['estado', 'Estado'], ['total', 'Total', bob],
        ]} />
      </>}
    </>}
  </>
}

function GraficosDashboard({ data }) {
  const previo = data.anterior.periodo
  const rows = {
    ...data.graficos,
    pagos: data.cobros.metodos.filter((row) => Number(row.cobros)).map((row) => ({ ...row, nombre: row.metodo })),
    comparacion: data.indicadores.ventas || data.indicadores.anuladas || data.anterior.indicadores.ventas || data.anterior.indicadores.anuladas
      ? [
          { nombre: 'Anterior', ...data.anterior.indicadores },
          { nombre: 'Seleccionado', ...data.indicadores },
        ]
      : [],
  }
  return <section aria-labelledby="dashboard-analisis">
    <h2 className="h5" id="dashboard-analisis">Análisis comercial</h2>
    <p className="small text-body-secondary">Período anterior comparable · {previo.desde} al {previo.hasta}</p>
    <Suspense fallback={<p role="status">Cargando gráficos…</p>}>
      <div className="row g-3">
        {charts.map(([key, title, series, format, line]) => <div className={key === 'evolucion' ? 'col-12' : 'col-12 col-lg-6'} key={key}>
          <Grafico title={title} rows={rows[key]} series={series} format={format} line={line} />
        </div>)}
      </div>
    </Suspense>
  </section>
}

import { Bar, BarChart, CartesianGrid, Legend, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'

const colors = ['#2158ab', '#00806d', '#a65018']

export default function GraficoReporte({ title, rows, series, format, line = false }) {
  const data = rows.map((row) => Object.fromEntries([
    ['nombre', row.nombre],
    ...series.map(([key]) => [key, Number(row[key])]),
  ]))
  const Chart = line ? LineChart : BarChart
  const Mark = line ? Line : Bar

  return <section className="catalog-panel h-100" aria-label={title}>
    <h2 className="h6">{title}</h2>
    {!data.length ? <p className="text-body-secondary mb-0">Sin datos para el período.</p> : <>
      <ResponsiveContainer width="100%" height={255} minWidth={0} initialDimension={{ width: 320, height: 255 }}>
        <Chart data={data} margin={{ left: 2, right: 14 }}>
          <CartesianGrid strokeDasharray="3 3" vertical={false} />
          <XAxis dataKey="nombre" tick={{ fontSize: 11 }} minTickGap={28} tickFormatter={(value) => String(value).length > 13 ? String(value).slice(0, 12) + '…' : value} />
          <YAxis width={62} tick={{ fontSize: 11 }} />
          <Tooltip formatter={(value) => format(value)} />
          {series.length > 1 && <Legend />}
          {series.map(([key, label], index) =>
            <Mark key={key} dataKey={key} name={label} stroke={colors[index]} fill={colors[index]} isAnimationActive={false} />)}
        </Chart>
      </ResponsiveContainer>
      <details>
        <summary className="text-body-secondary small">Ver valores del gráfico</summary>
        <div className="table-responsive"><table className="table table-sm mb-0">
          <thead><tr><th scope="col">Grupo</th>{series.map(([key, label]) => <th scope="col" key={key}>{label}</th>)}</tr></thead>
          <tbody>{rows.map((row, index) => <tr key={row.id ?? index}><th scope="row">{row.nombre}</th>
            {series.map(([key]) => <td key={key}>{format(row[key])}</td>)}</tr>)}</tbody>
        </table></div>
      </details>
    </>}
  </section>
}

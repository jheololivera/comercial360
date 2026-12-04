import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { api, errorMessage } from './api'
import { findBarcode, getProduct, listProducts } from './catalogApi'
import BarcodeScanner from './BarcodeScanner'
import { ClienteForm } from './Clientes'
import VentaNota from './VentaNota'

function cents(value) {
  const input = String(value)
  if (!/^\d+(\.\d{1,2})?$/.test(input)) return null
  const [whole, part = ''] = input.split('.')
  return BigInt(whole) * 100n + BigInt(part.padEnd(2, '0'))
}

function amount(value) {
  const units = value / 100n
  return `${units}.${String(value % 100n).padStart(2, '0')}`
}

export default function PuntoVenta({ userId }) {
  const pendingKey = userId ? `comercial360.venta-pendiente.${userId}` : null
  const [previousAttempt] = useState(() => {
    if (!pendingKey) return null
    try {
      return JSON.parse(sessionStorage.getItem(pendingKey))
    } catch {
      return null
    }
  })
  const [currency, setCurrency] = useState('')
  const [cart, setCart] = useState([])
  const [matches, setMatches] = useState(null)
  const [scanner, setScanner] = useState(null)
  const [customer, setCustomer] = useState(null)
  const [customerMatches, setCustomerMatches] = useState(null)
  const [newCustomer, setNewCustomer] = useState(false)
  const [method, setMethod] = useState('EFECTIVO')
  const [received, setReceived] = useState('')
  const [qr, setQr] = useState(false)
  const [reference, setReference] = useState('')
  const [serialOptions, setSerialOptions] = useState(null)
  const [sale, setSale] = useState(null)
  const [note, setNote] = useState(false)
  const [busy, setBusy] = useState(false)
  const [uncertain, setUncertain] = useState(Boolean(previousAttempt))
  const [error, setError] = useState('')
  const pending = useRef(previousAttempt)
  const locked = useRef(false)
  const scanInput = useRef(null)

  useEffect(() => {
    const request = new AbortController()
    api.get('/api/negocio/moneda', { signal: request.signal })
      .then(({ data }) => { if (!request.signal.aborted) setCurrency(data.moneda) })
      .catch((failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) })
    return () => request.abort()
  }, [])

  function add(product) {
    if (!product.activo || !product.stock_actual) {
      setError('El producto está inactivo o agotado.')
      return
    }
    setCart((items) => {
      const previous = items.find((item) => item.id === product.id)
      return previous ? items.map((item) => item.id !== product.id ? item : {
        ...item, stock_actual: product.stock_actual,
        cantidad: Math.min(Number(item.cantidad) + 1, product.stock_actual),
      }) : [...items, { ...product, precio: product.precio_venta, cantidad: 1, series: [] }]
    })
    setMatches(null)
  }

  function update(id, changes) {
    setCart((items) => items.map((item) => item.id === id ? { ...item, ...changes } : item))
  }

  function toggleSerial(id, series) {
    setCart((items) => items.map((item) => item.id !== id ? item : {
      ...item, series: item.series.includes(series) ? item.series.filter((value) => value !== series) : [...item.series, series],
    }))
  }

  async function runSearch(operation) {
    setError('')
    try {
      await operation()
    } catch (failure) {
      setError(failure.response?.status === 404 ? 'No se encontró un producto con ese código.' : errorMessage(failure))
    }
  }

  function read(code) {
    if (!code.trim() || uncertain || busy) return
    runSearch(async () => {
      add(await findBarcode(code.trim()))
      if (scanInput.current) { scanInput.current.value = ''; scanInput.current.focus() }
    })
  }

  function serials(item, series, page = 1) {
    if (!item) return
    runSearch(async () => {
      const { data } = await api.get('/api/inventario/unidades', { params: {
        producto_id: item.id, disponible: 1, page, ...(series ? { serie: series } : {}),
      } })
      if (series) {
        if (!data.data.length) setError('La serie no está disponible para este producto.')
        else if (!item.series.includes(series)) toggleSerial(item.id, series)
      } else setSerialOptions({ id: item.id, list: data.data, page: data.current_page, lastPage: data.last_page })
    })
  }

  const valid = cart.every((item) => {
    const price = cents(item.precio)
    const count = Number(item.cantidad)
    return price !== null && price >= cents(item.precio_minimo) && price <= cents(item.precio_venta)
      && Number.isInteger(count) && count > 0 && count <= item.stock_actual && (!item.requiere_serie || item.series.length === count)
  })
  const total = cart.reduce((sum, item) => sum + (cents(item.precio) ?? 0n) * BigInt(/^\d+$/.test(String(item.cantidad)) ? item.cantidad : 0), 0n)
  const cash = cents(received)

  function remember(value) {
    if (!pendingKey) return
    try {
      if (value) sessionStorage.setItem(pendingKey, JSON.stringify(value))
      else sessionStorage.removeItem(pendingKey)
    } catch {
      // The in-memory request still supports retry if browser storage is unavailable.
    }
  }

  async function confirm(event) {
    event.preventDefault()
    if (locked.current) return
    if (!pending.current && (!valid || !cart.length || !currency || (method === 'EFECTIVO' ? cash === null || cash < total : !qr))) return
    locked.current = true
    setBusy(true)
    setError('')
    pending.current ??= {
      clave: crypto.randomUUID(), moneda: currency, cliente_id: customer?.id ?? null,
      lineas: cart.map((item) => ({ producto_id: item.id, cantidad: Number(item.cantidad), precio_unitario: String(item.precio), series: item.series })),
      pago: method === 'EFECTIVO' ? { metodo: method, recibido: received } : { metodo: method, confirmado: true, referencia: reference },
    }
    remember(pending.current)
    try {
      const { data } = await api.post('/api/ventas', pending.current)
      pending.current = null
      remember(null)
      setUncertain(false)
      setSale(data.data)
    } catch (failure) {
      if (failure.response?.status === 422) {
        pending.current = null
        remember(null)
        setUncertain(false)
        setError(errorMessage(failure))
      } else {
        setUncertain(true)
        setError('No se pudo verificar la confirmación. Reintenta la misma operación o revisa el historial.')
      }
    } finally {
      locked.current = false
      setBusy(false)
    }
  }

  function reset() {
    setSale(null); setNote(false); setCart([]); setCustomer(null); setCustomerMatches(null)
    setReceived(''); setMethod('EFECTIVO'); setQr(false); setReference(''); setError(''); setSerialOptions(null)
  }

  if (sale) return <>
    <h1>Venta registrada</h1>
    <p className="alert alert-success">{sale.numero} · {sale.moneda} {sale.total}{sale.pago.cambio !== null ? ` · Cambio ${sale.pago.cambio}` : ''}</p>
    <button className="btn btn-primary me-2" onClick={() => setNote(true)}>Ver nota</button>
    <button className="btn btn-outline-primary" onClick={reset}>Nueva venta</button>
    {note && <VentaNota sale={sale} onClose={() => setNote(false)} />}
  </>

  return <>
    <h1 className="mb-3">Punto de venta</h1>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {uncertain && <div className="alert alert-warning">
      <p className="mb-1">Hay una confirmación pendiente de verificar. El reintento conserva la misma venta.</p>
      <Link to="/ventas" target="_blank" rel="noopener">Consultar historial en otra pestaña</Link>
    </div>}
    <div className="catalog-panel mb-3">
      <fieldset className="row g-2 align-items-end" disabled={busy || uncertain}>
        <label className="col-md">Código comercial<input className="form-control" ref={scanInput} autoComplete="off" maxLength={100}
          onKeyDown={(event) => { if (event.key === 'Enter' && !event.repeat) read(event.currentTarget.value) }} /></label>
        <div className="col-auto">
          <button className="btn btn-outline-primary me-2" onClick={() => read(scanInput.current.value)}>Agregar código</button>
          <button className="btn btn-outline-primary" onClick={() => setScanner('producto')}>Escanear producto</button>
        </div>
        <form className="col-md d-flex flex-wrap gap-2 align-items-end" onSubmit={(event) => {
          event.preventDefault(); const q = new FormData(event.currentTarget).get('q')
          runSearch(async () => setMatches((await listProducts({ q })).data))
        }}>
          <label className="flex-grow-1">Nombre, SKU o modelo<input className="form-control" name="q" required maxLength={150} /></label>
          <button className="btn btn-outline-secondary">Buscar</button>
        </form>
      </fieldset>
      {matches && !uncertain && <ul className="list-group mt-3">
        {matches.map((item) => <li className="list-group-item" key={item.id}><button className="btn btn-outline-primary btn-sm"
          onClick={() => add(item)} disabled={busy || !item.stock_actual || !item.activo}>Agregar {item.nombre} · {item.sku}</button>
          <span className="ms-2">{item.stock_actual} disponibles</span></li>)}
        {!matches.length && <li className="list-group-item">No se encontraron productos.</li>}
      </ul>}
    </div>
    {scanner && !uncertain && <BarcodeScanner serial={scanner !== 'producto'} onClose={() => setScanner(null)} onRead={(code) => {
      if (scanner === 'producto') read(code)
      else serials(cart.find((item) => item.id === scanner), code)
      setScanner(null)
    }} />}
    <section className="catalog-panel mb-3" aria-label="Carrito">
      <h2 className="h5">Carrito</h2>
      {!cart.length && <p>Agrega un producto para comenzar.</p>}
      {cart.map((item) => <fieldset key={item.id} disabled={busy || uncertain} className="border rounded-3 p-2 mb-2">
        <div className="d-flex justify-content-between flex-wrap gap-2"><strong className="text-break">{item.nombre} · {item.sku}</strong>
          <button className="btn btn-sm btn-outline-danger" onClick={() => setCart((rows) => rows.filter((row) => row.id !== item.id))}>Quitar</button></div>
        <div className="row g-2 mt-1">
          <label className="col-sm">Cantidad<input className="form-control" type="number" min="1" max={item.stock_actual}
            value={item.cantidad} onChange={(event) => update(item.id, { cantidad: event.target.value })} /></label>
          <label className="col-sm">Precio negociado<input className="form-control" type="number" min={item.precio_minimo} max={item.precio_venta} step="0.01"
            value={item.precio} onChange={(event) => update(item.id, { precio: event.target.value })} /></label>
          <div className="col-sm">Lista {item.precio_venta}<br />Mínimo {item.precio_minimo}<br />Disponibles {item.stock_actual}</div>
        </div>
        <button className="btn btn-sm btn-link px-0" onClick={() => runSearch(async () => {
          const latest = await getProduct(item.id)
          update(item.id, { stock_actual: latest.activo ? latest.stock_actual : 0, precio_minimo: latest.precio_minimo, precio_venta: latest.precio_venta })
        })}>Actualizar disponibilidad</button>
        {item.requiere_serie && <div className="mt-2">
          <p className="mb-2">Series seleccionadas: {item.series.length} de {item.cantidad}</p>
          {item.series.map((series) => <button key={series} className="btn btn-sm btn-outline-secondary me-2" onClick={() => toggleSerial(item.id, series)}>Quitar {series}</button>)}
          <button className="btn btn-sm btn-outline-primary me-2" onClick={() => serials(item)}>Ver series disponibles</button>
          <button className="btn btn-sm btn-outline-primary" onClick={() => setScanner(item.id)}>Escanear serie</button>
          <label className="d-block mt-2">Serie manual<input className="form-control" autoComplete="off" maxLength={120} onKeyDown={(event) => {
            if (event.key === 'Enter' && !event.repeat && event.currentTarget.value.trim()) {
              serials(item, event.currentTarget.value.trim()); event.currentTarget.value = ''
            }
          }} /></label>
          {serialOptions?.id === item.id && <div className="mt-2">
            {serialOptions.list.map((unit) => <button key={unit.id} className="btn btn-sm btn-outline-secondary me-2" disabled={item.series.includes(unit.serie)}
              onClick={() => toggleSerial(item.id, unit.serie)}>Seleccionar {unit.serie}</button>)}
            {!serialOptions.list.length && <p>No se encontraron series disponibles.</p>}
            {serialOptions.lastPage > 1 && <div className="mt-2 d-flex gap-2">
              <button className="btn btn-sm btn-outline-secondary" disabled={serialOptions.page <= 1}
                onClick={() => serials(item, undefined, serialOptions.page - 1)}>Series anteriores</button>
              <button className="btn btn-sm btn-outline-secondary" disabled={serialOptions.page >= serialOptions.lastPage}
                onClick={() => serials(item, undefined, serialOptions.page + 1)}>Más series</button>
            </div>}
          </div>}
        </div>}
      </fieldset>)}
    </section>
    {!uncertain && <section className="catalog-panel mb-3">
      <h2 className="h5">Cliente</h2>
      <p>{customer?.nombre ?? 'Consumidor final'}</p>
      <form className="row g-2 align-items-end" onSubmit={(event) => {
        event.preventDefault(); const q = new FormData(event.currentTarget).get('q')
        runSearch(async () => setCustomerMatches((await api.get('/api/clientes', { params: { q } })).data.data))
      }}>
        <label className="col-md">Nombre, documento o teléfono<input className="form-control" name="q" required /></label>
        <div className="col-auto"><button className="btn btn-outline-secondary" disabled={busy}>Buscar cliente</button></div>
      </form>
      {customerMatches && <ul className="list-group mt-2">
        {customerMatches.map((item) => <li className="list-group-item" key={item.id}><button className="btn btn-sm btn-outline-primary"
          onClick={() => { setCustomer(item); setCustomerMatches(null) }}>Seleccionar {item.nombre}{item.documento ? ` · ${item.documento}` : ''}</button></li>)}
        {!customerMatches.length && <li className="list-group-item">No se encontraron clientes.</li>}
      </ul>}
      <button className="btn btn-sm btn-outline-primary mt-2 me-2" disabled={busy} onClick={() => setNewCustomer(true)}>Nuevo cliente</button>
      {customer && <button className="btn btn-sm btn-outline-secondary mt-2" disabled={busy} onClick={() => setCustomer(null)}>Usar consumidor final</button>}
    </section>}
    {newCustomer && !uncertain && <ClienteForm customer={{}} onCancel={() => setNewCustomer(false)}
      onSaved={(item) => { setCustomer(item); setNewCustomer(false); setCustomerMatches(null) }} />}
    <form className="catalog-panel" onSubmit={confirm}>
      <h2 className="h5">Pago al contado</h2>
      {!uncertain && <fieldset className="row g-2" disabled={busy}>
        <label className="col-md">Método<select className="form-select" value={method} onChange={(event) => setMethod(event.target.value)}>
          <option value="EFECTIVO">Efectivo</option><option value="QR">QR</option></select></label>
        {method === 'EFECTIVO' ? <label className="col-md">Efectivo recibido<input className="form-control" type="number" min="0" step="0.01"
          value={received} onChange={(event) => setReceived(event.target.value)} required /></label> : <>
          <label className="col-md">Referencia QR<input className="form-control" maxLength={120} value={reference} onChange={(event) => setReference(event.target.value)} /></label>
          <label className="col-12"><input type="checkbox" checked={qr} onChange={(event) => setQr(event.target.checked)} /> Confirmo que recibí el pago QR</label>
        </>}
      </fieldset>}
      {!uncertain && <p className="mt-3 mb-1"><strong>Total {currency} {amount(total)}</strong></p>}
      {!uncertain && method === 'EFECTIVO' && cash !== null && cash >= total && <p>Cambio {currency} {amount(cash - total)}</p>}
      <button className="btn btn-primary" disabled={busy || (!uncertain && (!cart.length || !valid || !currency || (method === 'EFECTIVO' ? cash === null || cash < total : !qr)))}>
        {busy ? 'Confirmando…' : uncertain ? 'Reintentar confirmación' : 'Confirmar venta'}
      </button>
    </form>
  </>
}

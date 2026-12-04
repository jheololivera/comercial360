import { useState } from 'react'
import { Link } from 'react-router'
import BarcodeScanner from './BarcodeScanner'
import { errorMessage } from './api'
import { findBarcode, listProducts } from './catalogApi'

export function stockPayload(lines, costs) {
  return lines.map((line) => ({
    producto_id: line.producto_id, cantidad: Number(line.cantidad),
    series: line.requiere_serie ? line.seriesText.split(/\r?\n/).map((item) => item.trim()).filter(Boolean) : [],
    ...(costs ? { costo_unitario: line.costo_unitario } : {}),
  }))
}

export function loadStockLines(lines) {
  return lines.map((line) => ({ ...line, seriesText: (line.series ?? []).join('\n'), costo_unitario: line.costo_unitario ?? '' }))
}

export default function StockLines({ lines, onChange, costs, isAdmin, disabled }) {
  const [term, setTerm] = useState('')
  const [code, setCode] = useState('')
  const [results, setResults] = useState(null)
  const [scanner, setScanner] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  function add(product) {
    onChange((previous) => previous.some((line) => line.producto_id === product.id)
      ? previous.map((line) => line.producto_id === product.id ? { ...line, cantidad: Number(line.cantidad) + 1 } : line)
      : [...previous, { producto_id: product.id, nombre: product.nombre, sku: product.sku,
        requiere_serie: product.requiere_serie, cantidad: 1, costo_unitario: '', seriesText: '' }])
  }

  async function read(value) {
    if (!value.trim() || busy) return
    setBusy(true)
    setError('')
    try {
      const product = await findBarcode(value.trim())
      if (!product.activo) {
        setError('El producto está inactivo.')
        return
      }
      add(product)
      setCode('')
    } catch (failure) {
      setError(failure.response?.status === 404 ? 'Código desconocido. Busca el producto por nombre o SKU.' : errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  async function search() {
    if (!term.trim() || busy) return
    setBusy(true)
    setError('')
    try {
      const response = await listProducts({ q: term.trim() })
      setResults(response.data.filter((item) => item.activo))
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  function update(id, field, value) {
    onChange((previous) => previous.map((line) => line.producto_id === id ? { ...line, [field]: value } : line))
  }

  return (
    <section className="mb-3" aria-label="Productos de la operación">
      <div className="row g-2 align-items-end mb-3">
        <label className="col-md">Código comercial
          <input className="form-control" value={code} disabled={disabled} autoComplete="off" onChange={(event) => setCode(event.target.value)}
            onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); if (!event.repeat) read(code) } }} />
        </label>
        <div className="col-auto d-flex gap-2">
          <button type="button" className="btn btn-outline-primary" disabled={busy || disabled} onClick={() => read(code)}>Agregar código</button>
          <button type="button" className="btn btn-outline-primary" disabled={busy || disabled} onClick={() => setScanner('producto')}>Escanear producto</button>
        </div>
        <label className="col-md">Nombre, modelo o SKU
          <input className="form-control" value={term} disabled={disabled} onChange={(event) => setTerm(event.target.value)}
            onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); search() } }} />
        </label>
        <div className="col-auto"><button type="button" className="btn btn-outline-secondary" disabled={busy || disabled} onClick={search}>Buscar productos</button></div>
      </div>
      {scanner && <BarcodeScanner serial={scanner !== 'producto'} onClose={() => setScanner(null)} onRead={(value) => {
        if (scanner === 'producto') read(value)
        else {
          const line = lines.find((item) => item.producto_id === scanner)
          if (line && !line.seriesText.split(/\r?\n/).includes(value)) {
            update(scanner, 'seriesText', [line.seriesText.trim(), value].filter(Boolean).join('\n'))
          }
        }
        setScanner(null)
      }} />}
      {busy && <p role="status">Buscando producto…</p>}
      {error && <p className="alert alert-danger" role="alert">{error}</p>}
      {isAdmin && (error || results?.length === 0) && <p><Link to="/productos" target="_blank" rel="noopener">Abrir el catálogo para registrar un producto</Link></p>}
      {!isAdmin && (error || results?.length === 0) && <p>Si el producto aún no existe, solicita su alta al administrador.</p>}
      {results && <ul className="list-group mb-3">
        {results.length ? results.map((item) => <li className="list-group-item" key={item.id}><button type="button" className="btn btn-sm btn-outline-primary"
          disabled={disabled} onClick={() => { add(item); setResults(null) }}>Agregar {item.nombre} · {item.sku}</button></li>)
          : <li className="list-group-item">No se encontraron productos activos.</li>}
      </ul>}
      {lines.map((line) => <div className="border rounded-3 p-3 mb-2" key={line.producto_id}>
        <div className="d-flex justify-content-between gap-2"><strong>{line.nombre} · {line.sku}</strong>
          <button type="button" className="btn btn-outline-danger btn-sm" disabled={disabled} onClick={() => onChange((rows) => rows.filter((item) => item.producto_id !== line.producto_id))}>Quitar</button>
        </div>
        <div className="row g-2 mt-1">
          <label className="col-sm">Cantidad<input className="form-control" type="number" min="1" max="100000" step="1" required
            value={line.cantidad} disabled={disabled} onChange={(event) => update(line.producto_id, 'cantidad', event.target.value)} /></label>
          {costs && <label className="col-sm">Costo unitario (BOB)<input className="form-control" type="number" min="0" step="0.000001" required
            value={line.costo_unitario} disabled={disabled} onChange={(event) => update(line.producto_id, 'costo_unitario', event.target.value)} /></label>}
          {line.requiere_serie && <div className="col-12">
            <label className="d-block">Números de serie, uno por unidad<textarea className="form-control" rows={3}
              value={line.seriesText} disabled={disabled} onChange={(event) => update(line.producto_id, 'seriesText', event.target.value)} required /></label>
            <button type="button" className="btn btn-outline-secondary btn-sm mt-2" disabled={disabled}
              onClick={() => setScanner(line.producto_id)}>Escanear número de serie</button>
          </div>}
        </div>
      </div>)}
    </section>
  )
}

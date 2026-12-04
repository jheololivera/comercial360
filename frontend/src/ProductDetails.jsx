import { useState } from 'react'
import { errorMessage } from './api'
import BarcodeScanner from './BarcodeScanner'
import { addBarcode, removeBarcode } from './catalogApi'

const currency = new Intl.NumberFormat('es-BO', { style: 'currency', currency: 'BOB' })

export default function ProductDetails({ product, isAdmin, onChange, onEdit, onClose }) {
  const [scanner, setScanner] = useState(false)
  const [code, setCode] = useState('')
  const [removing, setRemoving] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  async function changeBarcode(event) {
    event.preventDefault()
    setBusy(true)
    setError('')
    try {
      if (removing) {
        await removeBarcode(product.id, removing.id)
        onChange({ ...product, codigos: product.codigos.filter((item) => item.id !== removing.id) })
        setRemoving(null)
      } else {
        const saved = await addBarcode(product.id, code.trim())
        onChange({ ...product, codigos: [...product.codigos, saved] })
        setCode('')
      }
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="catalog-panel" aria-labelledby="product-details-title">
      <div className="d-flex flex-wrap gap-2 justify-content-between mb-3">
        <div><p className="text-secondary mb-1">{product.sku}</p><h1 id="product-details-title">{product.nombre}</h1></div>
        <div className="d-flex gap-2 align-items-start">
          {isAdmin && <button className="btn btn-primary" onClick={onEdit} disabled={busy}>Editar producto</button>}
          <button className="btn btn-outline-secondary" onClick={onClose} disabled={busy}>Volver al catálogo</button>
        </div>
      </div>
      <dl className="row g-2">
        {[
          ['Modelo', product.modelo || '—'], ['Categoría', product.categoria.nombre], ['Marca', product.marca.nombre],
          ['Precio de venta', currency.format(product.precio_venta)], ['Precio mínimo', currency.format(product.precio_minimo)],
          ['Disponibles', product.stock_actual], ['Stock mínimo', product.stock_minimo],
          ['Número de serie', product.requiere_serie ? 'Requerido' : 'Opcional'],
          ...(isAdmin ? [['Costo promedio', `BOB ${product.costo_promedio}`], ['Estado', product.activo ? 'Activo' : 'Inactivo']] : []),
        ].map(([label, value]) => <div className="col-6 col-lg-3" key={label}><dt>{label}</dt><dd>{value}</dd></div>)}
      </dl>
      {product.descripcion && <p className="text-break">{product.descripcion}</p>}
      {Object.keys(product.caracteristicas).length > 0 && (
        <><h2 className="h5">Características</h2><dl className="row g-2">
          {Object.entries(product.caracteristicas).map(([key, entry]) => <div className="col-6 col-lg-3 text-break" key={key}><dt>{key}</dt><dd>{entry}</dd></div>)}
        </dl></>
      )}
      <h2 className="h5 mt-3">Códigos de barras</h2>
      {product.codigos.length > 0 ? (
        <ul className="list-group mb-3">
          {product.codigos.map((item) => <li className="list-group-item d-flex justify-content-between align-items-center gap-2" key={item.id}>
            <code className="text-break">{item.codigo}</code>
            {isAdmin && <button className="btn btn-sm btn-outline-danger" onClick={() => setRemoving(item)} disabled={busy}>Retirar código</button>}
          </li>)}
        </ul>
      ) : <p className="text-secondary">Este producto no tiene códigos registrados.</p>}
      {error && <p className="alert alert-danger" role="alert">{error}</p>}
      {isAdmin && (removing ? (
        <form className="alert alert-warning" onSubmit={changeBarcode}>
          <p>¿Retirar el código <strong>{removing.codigo}</strong> de este producto?</p>
          <button className="btn btn-danger me-2" disabled={busy}>Confirmar retiro</button>
          <button className="btn btn-outline-secondary" type="button" disabled={busy} onClick={() => setRemoving(null)}>Cancelar</button>
        </form>
      ) : (
        <>
          {scanner && <BarcodeScanner onClose={() => setScanner(false)} onRead={(value) => { setCode(value); setScanner(false) }} />}
          <form onSubmit={changeBarcode}>
            <label className="form-label" htmlFor="product-code">Nuevo código</label>
            <div className="d-flex flex-wrap gap-2">
              <input className="form-control catalog-code-input" id="product-code" value={code} onChange={(event) => setCode(event.target.value)} maxLength={100} autoComplete="off" required />
              <button className="btn btn-primary" disabled={busy}>Agregar código</button>
              <button className="btn btn-outline-primary" type="button" disabled={busy || scanner} onClick={() => setScanner(true)}>Escanear</button>
            </div>
          </form>
        </>
      ))}
    </section>
  )
}

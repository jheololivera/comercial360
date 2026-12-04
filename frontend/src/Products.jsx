import { useEffect, useState } from 'react'
import { errorMessage } from './api'
import { findBarcode, getProduct, listLabels, listProducts } from './catalogApi'
import BarcodeScanner from './BarcodeScanner'
import CatalogTransfer from './CatalogTransfer'
import ProductDetails from './ProductDetails'
import ProductEditor from './ProductEditor'

const emptyFilters = { q: '', categoria_id: '', marca_id: '', disponibilidad: '', page: 1 }
const currency = new Intl.NumberFormat('es-BO', { style: 'currency', currency: 'BOB' })

export default function Products({ isAdmin }) {
  const [search, setSearch] = useState('')
  const [filters, setFilters] = useState(emptyFilters)
  const [result, setResult] = useState(null)
  const [labels, setLabels] = useState({ categories: [], brands: [] })
  const [failure, setFailure] = useState('')
  const [actionError, setActionError] = useState('')
  const [notice, setNotice] = useState('')
  const [revision, setRevision] = useState(0)
  const [product, setProduct] = useState(null)
  const [editing, setEditing] = useState(false)
  const [transfer, setTransfer] = useState(false)
  const [scanner, setScanner] = useState(false)
  const [opening, setOpening] = useState(false)

  useEffect(() => {
    const request = new AbortController()
    Promise.all([listLabels('categorias', request.signal), listLabels('marcas', request.signal)]).then(
      ([categories, brands]) => { if (!request.signal.aborted) setLabels({ categories, brands }) },
      (error) => { if (!request.signal.aborted) setActionError(errorMessage(error)) },
    )
    return () => request.abort()
  }, [revision])

  useEffect(() => {
    const request = new AbortController()
    const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''))
    listProducts(params, request.signal).then(
      (response) => { if (!request.signal.aborted) setResult(response) },
      (error) => { if (!request.signal.aborted) setFailure(errorMessage(error)) },
    )
    return () => request.abort()
  }, [filters, revision])

  function resetList() {
    setResult(null)
    setFailure('')
  }

  function reload() {
    resetList()
    setRevision((value) => value + 1)
  }

  function filter(fields) {
    resetList()
    setFilters((previous) => ({ ...previous, page: 1, ...fields }))
  }

  async function open(loadProduct, barcode = false) {
    if (opening) return
    setOpening(true)
    setActionError('')
    try {
      setProduct(await loadProduct())
      setTransfer(false)
      setScanner(false)
    } catch (error) {
      setActionError(barcode && error.response?.status === 404 ? 'No hay un producto visible con ese código.' : errorMessage(error))
    } finally {
      setOpening(false)
    }
  }

  if (editing) return <ProductEditor key={product?.id ?? 'new'} product={product ?? {}} {...labels}
    onClose={() => setEditing(false)} onSave={(saved) => { setProduct(saved); setEditing(false); reload() }} />

  if (product) return <ProductDetails key={product.id} product={product} isAdmin={isAdmin}
    onEdit={() => setEditing(true)} onClose={() => { setProduct(null); reload() }} onChange={setProduct} />

  return (
    <>
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 className="mb-0">Productos</h1>
        {isAdmin && <div className="d-flex flex-wrap gap-2">
          <button className="btn btn-outline-primary" onClick={() => { setScanner(false); setTransfer(!transfer) }}>Importar / exportar</button>
          <button className="btn btn-primary" onClick={() => { setTransfer(false); setScanner(false); setEditing(true) }}>Nuevo producto</button>
        </div>}
      </div>
      {notice && <p className="alert alert-success" role="status">{notice}</p>}
      {transfer && <CatalogTransfer onClose={() => setTransfer(false)} onImported={(count) => {
        setNotice(`Productos importados: ${count}.`); setTransfer(false); reload()
      }} />}
      <div className="catalog-panel mb-3">
        <form className="row g-2 align-items-end mb-3" onSubmit={(event) => { event.preventDefault(); filter({ q: search.trim() }) }}>
          <label className="col-md">Buscar por nombre, SKU, modelo o código
            <input className="form-control" name="q" value={search} onChange={(event) => setSearch(event.target.value)} maxLength={150} autoComplete="off" />
          </label>
          <div className="col-auto d-flex flex-wrap gap-2">
            <button className="btn btn-primary">Buscar</button>
            <button className="btn btn-outline-primary" type="button" disabled={opening || scanner} onClick={() => { setTransfer(false); setScanner(true) }}>Escanear código</button>
          </div>
        </form>
        <div className="row g-2">
          <label className="col-md">Categoría<select className="form-select" value={filters.categoria_id} onChange={(event) => filter({ categoria_id: event.target.value })}>
            <option value="">Todas</option>{labels.categories.map((item) => <option key={item.id} value={item.id}>{item.nombre}</option>)}
          </select></label>
          <label className="col-md">Marca<select className="form-select" value={filters.marca_id} onChange={(event) => filter({ marca_id: event.target.value })}>
            <option value="">Todas</option>{labels.brands.map((item) => <option key={item.id} value={item.id}>{item.nombre}</option>)}
          </select></label>
          <label className="col-md">Disponibilidad<select className="form-select" value={filters.disponibilidad} onChange={(event) => filter({ disponibilidad: event.target.value })}>
            <option value="">Todas</option><option value="disponible">Con stock</option><option value="bajo">Stock bajo</option><option value="agotado">Agotados</option>
          </select></label>
        </div>
      </div>
      {scanner && <BarcodeScanner onClose={() => setScanner(false)} onRead={(code) => {
        setScanner(false)
        open(() => findBarcode(code), true)
      }} />}
      {actionError && <p className="alert alert-danger" role="alert">{actionError}</p>}
      {opening && <p role="status">Cargando producto…</p>}
      {failure && <div className="alert alert-danger" role="alert">{failure} <button className="btn btn-sm btn-outline-danger" onClick={reload}>Reintentar</button></div>}
      {!failure && !result && <p role="status">Cargando catálogo…</p>}
      {result && <section className="catalog-panel" aria-label="Catálogo de productos">
        <div className="table-responsive">
          <table className="table align-middle mb-0">
            <thead><tr><th>Producto</th><th>SKU</th><th>Marca</th><th>Precio</th><th>Disponibilidad</th>{isAdmin && <th>Estado</th>}<th>Acciones</th></tr></thead>
            <tbody>{result.data.map((item) => <tr key={item.id}>
              <td><strong>{item.nombre}</strong><div className="small text-secondary">{item.modelo}</div></td><td>{item.sku}</td>
              <td>{item.marca.nombre}</td><td>{currency.format(item.precio_venta)}</td>
              <td><span className={item.stock_actual === 0 ? 'text-danger' : item.stock_actual <= item.stock_minimo ? 'text-warning-emphasis' : 'text-success'}>
                {item.stock_actual === 0 ? 'Agotado' : item.stock_actual <= item.stock_minimo ? `Stock bajo · ${item.stock_actual}` : `${item.stock_actual} disponibles`}
              </span></td>
              {isAdmin && <td>{item.activo ? 'Activo' : 'Inactivo'}</td>}
              <td><button className="btn btn-sm btn-outline-secondary text-nowrap" disabled={opening} aria-label={`Ver ${item.nombre}`} onClick={() => open(() => getProduct(item.id))}>Ver detalle</button></td>
            </tr>)}</tbody>
          </table>
        </div>
        {result.data.length === 0 && <p className="text-secondary mt-3 mb-0">No se encontraron productos.</p>}
        {result.meta.last_page > 1 && <nav className="d-flex align-items-center gap-2 mt-3" aria-label="Páginas de productos">
          <button className="btn btn-outline-secondary btn-sm" disabled={filters.page <= 1} onClick={() => filter({ page: filters.page - 1 })}>Anterior</button>
          <span>Página {filters.page} de {result.meta.last_page}</span>
          <button className="btn btn-outline-secondary btn-sm" disabled={filters.page >= result.meta.last_page} onClick={() => filter({ page: filters.page + 1 })}>Siguiente</button>
        </nav>}
      </section>}
    </>
  )
}

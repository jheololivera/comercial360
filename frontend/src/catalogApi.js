import { api } from './api'

const root = '/api/catalogo'

export async function listProducts(params, signal) {
  const { data } = await api.get(`${root}/productos`, { params, signal })
  return data
}

export async function getProduct(id, signal) {
  const { data } = await api.get(`${root}/productos/${id}`, { signal })
  return data.data
}

export async function findBarcode(codigo) {
  const { data } = await api.get(`${root}/productos/codigo`, { params: { codigo } })
  return data.data
}

export async function saveProduct(id, fields) {
  const response = id
    ? await api.patch(`${root}/productos/${id}`, fields)
    : await api.post(`${root}/productos`, fields)
  return response.data.data
}

export async function listLabels(tipo, signal) {
  const { data } = await api.get(`${root}/${tipo}`, { signal })
  return data.data
}

export async function saveLabel(tipo, id, fields) {
  const response = id ? await api.patch(`${root}/${tipo}/${id}`, fields) : await api.post(`${root}/${tipo}`, fields)
  return response.data.data
}

export async function removeLabel(tipo, id) {
  await api.delete(`${root}/${tipo}/${id}`)
}

export async function addBarcode(id, codigo) {
  const { data } = await api.post(`${root}/productos/${id}/codigos`, { codigo })
  return data.data
}

export async function removeBarcode(id, barcode) {
  await api.delete(`${root}/productos/${id}/codigos/${barcode}`)
}

export async function catalogUpload(file, digest) {
  const fields = new FormData()
  fields.append('archivo', file)
  if (digest) {
    fields.append('digest', digest)
    fields.append('confirmar', '1')
  }
  const action = digest ? 'importacion' : 'vista-previa'
  const { data } = await api.post(`${root}/archivos/${action}`, fields, { timeout: 60000 })
  return data
}

export async function downloadCatalog(action, format) {
  const { data } = await api.get(`${root}/archivos/${action}/${format}`, { responseType: 'blob', timeout: 60000 })
  const url = URL.createObjectURL(data)
  const link = document.createElement('a')
  link.href = url
  link.download = `${action === 'plantilla' ? 'plantilla-catalogo' : 'catalogo'}.${format}`
  document.body.appendChild(link)
  link.click()
  link.remove()
  window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}

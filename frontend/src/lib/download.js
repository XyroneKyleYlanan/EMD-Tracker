import api from './api'

export async function downloadFile(url, fallbackName = 'download') {
  const response = await api.get(url, { responseType: 'blob' })
  // Online, uploaded files come as a short-lived link to the private storage.
  if (response.data.type.includes('json')) {
    window.location.assign(JSON.parse(await response.data.text()).url)
    return
  }

  const disposition = response.headers['content-disposition'] || ''
  // A name with letters like "ñ" comes as filename*=UTF-8''..., next to a plain-letters copy.
  const encoded = /filename\*=UTF-8''([^;]+)/i.exec(disposition)
  const plain = /filename=(?:"([^"]+)"|([^;]+))/.exec(disposition)
  const filename = encoded ? decodeURIComponent(encoded[1]) : plain ? plain[1] ?? plain[2] : fallbackName

  const blobUrl = window.URL.createObjectURL(response.data)
  const a = document.createElement('a')
  a.href = blobUrl
  a.download = filename
  document.body.appendChild(a)
  a.click()
  a.remove()
  window.URL.revokeObjectURL(blobUrl)
}

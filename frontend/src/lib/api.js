import axios from 'axios'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL,
  headers: {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
  },
})

api.interceptors.request.use((config) => {
  const token = localStorage.getItem('emd_token')
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

const SIGNED_OUT_PAGES = ['/login', '/forgot-password', '/reset-password']

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      localStorage.removeItem('emd_token')
      localStorage.removeItem('emd_user')
      // An old saved login mustn't close the page an email link opened.
      if (!SIGNED_OUT_PAGES.includes(window.location.pathname)) {
        window.location.href = '/login'
      }
    }
    return Promise.reject(error)
  }
)

export default api

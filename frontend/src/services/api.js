import axios from 'axios'

const API_BASE_URL = 'http://localhost:8080'

// Axios instance oluştur
const api = axios.create({
  baseURL: API_BASE_URL,
  headers: {
    'Content-Type': 'application/json',
  },
})

// Request interceptor - her istekle birlikte token gönder
api.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem('admin_token')
    if (token) {
      config.headers.Authorization = `Bearer ${token}`
    }
    return config
  },
  (error) => {
    return Promise.reject(error)
  }
)

// Response interceptor - hataları yakala
api.interceptors.response.use(
  (response) => {
    return response
  },
  (error) => {
    // 401'de sayfa yenilemeyi sadece login dışındaki isteklerde ve token varken yap
    const status = error.response?.status
    const requestUrl = error.config?.url || ''
    const hasToken = !!localStorage.getItem('admin_token')
    const isLoginRequest = requestUrl.includes('/auth/login')
    if (status === 401 && hasToken && !isLoginRequest) {
      localStorage.removeItem('admin_token')
      // SPA yönlendirmesi: tam yenileme yerine konumu değiştiriyoruz
      if (typeof window !== 'undefined') {
        window.history.pushState({}, '', '/admin')
        // Uygulama seviyesinde route değişimini tetiklemek için hafif bir event yayınlayın
        window.dispatchEvent(new PopStateEvent('popstate'))
      }
    }
    return Promise.reject(error)
  }
)

// Auth API fonksiyonları
export const authAPI = {
  login: async (credentials) => {
    const response = await api.post('/auth/login', credentials)
    return response.data
  }
}

// Users API fonksiyonları
export const usersAPI = {
  getAll: async () => {
    const response = await api.get('/users')
    return response.data
  },
  
  getById: async (id) => {
    const response = await api.get(`/users/${id}`)
    return response.data
  },
  
  create: async (userData) => {
    const response = await api.post('/users', userData)
    return response.data
  },
  
  update: async (id, userData) => {
    const response = await api.put(`/users/${id}`, userData)
    return response.data
  },
  
  // Soft delete - Kullanıcıyı pasif yapar
  deactivate: async (id) => {
    const response = await api.patch(`/users/${id}/deactivate`)
    return response.data
  },
  
  // Kullanıcıyı aktif yapar
  activate: async (id) => {
    const response = await api.patch(`/users/${id}/activate`)
    return response.data
  },
  
  // Hard delete - Kullanıcıyı tamamen siler
  deletePermanent: async (id) => {
    const response = await api.delete(`/users/${id}/permanent`)
    return response.data
  },
  
  // Audit logları sil (kullanıcı silmeden önce)
  deleteAuditLogs: async (userId) => {
    const response = await api.delete(`/audit-logs/user/${userId}`)
    return response.data
  }
}

// Categories API fonksiyonları
export const categoriesAPI = {
  getAll: async () => {
    const response = await api.get('/categories')
    return response.data
  },
  
  getMain: async () => {
    const response = await api.get('/categories/main')
    return response.data
  },
  
  getSubcategories: async (parentId) => {
    const response = await api.get(`/categories/${parentId}/subcategories`)
    return response.data
  },
  
  getById: async (id) => {
    const response = await api.get(`/categories/${id}`)
    return response.data
  },
  
  create: async (categoryData) => {
    const response = await api.post('/categories', categoryData)
    return response.data
  },
  
  update: async (id, categoryData) => {
    const response = await api.put(`/categories/${id}`, categoryData)
    return response.data
  },
  
  delete: async (id, cascade = false) => {
    const response = await api.delete(`/categories/${id}`, {
      data: { cascade }
    })
    return response.data
  },
  
  deletePermanent: async (id, cascade = false) => {
    const response = await api.delete(`/categories/${id}/permanent`, {
      data: { cascade }
    })
    return response.data
  },
  
  activate: async (id) => {
    const response = await api.patch(`/categories/${id}/activate`)
    return response.data
  },
  
  deactivate: async (id) => {
    const response = await api.patch(`/categories/${id}/deactivate`)
    return response.data
  },
  
  activateWithChildren: async (id) => {
    const response = await api.patch(`/categories/${id}/activate-with-children`)
    return response.data
  },
  
  deactivateWithChildren: async (id) => {
    const response = await api.patch(`/categories/${id}/deactivate-with-children`)
    return response.data
  },
  
  uploadImage: async (id, imageFile) => {
    const formData = new FormData()
    formData.append('image', imageFile)
    
    const response = await api.post(`/categories/${id}/upload-image`, formData, {
      headers: {
        'Content-Type': 'multipart/form-data'
      }
    })
    return response.data
  },
  
  updateOrder: async (orderData, parentId = null) => {
    const payload = { order: orderData }
    if (parentId !== null) {
      payload.parent_id = parentId
    }
    const response = await api.patch('/categories/order', payload)
    return response.data
  }
}

// Upload API fonksiyonları
export const uploadAPI = {
  getInfo: async () => {
    const response = await api.get('/upload/info')
    return response.data
  }
}

// Products API fonksiyonları
export const productsAPI = {
  getAll: async () => {
    const response = await api.get('/products')
    return response.data
  },
  
  getById: async (id) => {
    const response = await api.get(`/products/${id}`)
    return response.data
  },
  
  getByCategory: async (categoryId) => {
    const response = await api.get(`/categories/${categoryId}/products`)
    return response.data
  },
  
  create: async (productData) => {
    const response = await api.post('/products', productData)
    return response.data
  },
  
  update: async (id, productData) => {
    const response = await api.put(`/products/${id}`, productData)
    return response.data
  },
  
  delete: async (id) => {
    const response = await api.delete(`/products/${id}`)
    return response.data
  }
}

export default api
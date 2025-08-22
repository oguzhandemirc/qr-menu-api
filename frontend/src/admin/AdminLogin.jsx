import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'react-toastify'
import { authAPI } from '../services/api'

const AdminLogin = () => {
  const navigate = useNavigate()
  const [credentials, setCredentials] = useState({
    username: '',
    password: ''
  })
  const [loading, setLoading] = useState(false)

  const handleSubmit = async (e) => {
    e.preventDefault()
    setLoading(true)

    try {
      const response = await authAPI.login(credentials)
      
      if (response.data && response.data.token) {
        // Token'ı kaydet
        localStorage.setItem('admin_token', response.data.token)
        localStorage.setItem('admin_user', JSON.stringify(response.data.user))
        
        toast.success('Başarıyla giriş yapıldı!')
        
        // Dashboard'a yönlendir
        navigate('/admin/dashboard')
      }
    } catch (error) {
      const errorMessage = error.response?.data?.message || ''
      const errorCode = error.response?.data?.error_code || ''
      const statusCode = error.response?.status
      
      let message = 'Giriş başarısız'
      let toastType = 'error'
      
      // Error code'a göre özel bildirimler
      switch (errorCode) {
        case 'user_not_found':
          message = '❌ Kullanıcı bulunamadı'
          toastType = 'error'
          break
        case 'invalid_password':
          message = '🔐 Geçersiz şifre'
          toastType = 'error'
          break
        case 'account_inactive':
          message = '🚫 Hesabınız pasif durumda. Lütfen yönetici ile iletişime geçin'
          toastType = 'warning'
          break
        default:
          // Error code yoksa status code'a göre kontrol
          switch (statusCode) {
            case 404:
              message = '❌ Kullanıcı bulunamadı'
              toastType = 'error'
              break
            case 401:
              message = '🔐 Geçersiz şifre'
              toastType = 'error'
              break
            case 403:
              message = '🚫 Hesabınız pasif durumda. Lütfen yönetici ile iletişime geçin'
              toastType = 'warning'
              break
            default:
              message = errorMessage || 'Giriş başarısız!'
              toastType = 'error'
              break
          }
          break
      }
      
      // Toast tipine göre bildirim göster
      if (toastType === 'warning') {
        toast.warning(message)
      } else {
        toast.error(message)
      }
    } finally {
      setLoading(false)
    }
  }

  const handleChange = (e) => {
    setCredentials({
      ...credentials,
      [e.target.name]: e.target.value
    })
  }

  return (
    <div className="min-h-screen bg-gray-300 flex items-center justify-center">
      <div className="max-w-md w-full bg-white rounded-lg shadow-md p-6">
        <div className="text-center mb-8">
          <h1 className="text-2xl font-bold text-gray-900">Admin Paneli</h1>
          <p className="text-gray-600">Giriş yapın</p>
        </div>

        <form onSubmit={handleSubmit} className="space-y-6">

          <div>
            <label htmlFor="username" className="block text-sm font-medium text-gray-700">
              Kullanıcı Adı
            </label>
            <input
              type="text"
              id="username"
              name="username"
              value={credentials.username}
              onChange={handleChange}
              required
              disabled={loading}
              className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 disabled:bg-gray-100"
              placeholder="admin"
            />
          </div>

          <div>
            <label htmlFor="password" className="block text-sm font-medium text-gray-700">
              Şifre
            </label>
            <input
              type="password"
              id="password"
              name="password"
              value={credentials.password}
              onChange={handleChange}
              required
              disabled={loading}
              className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 disabled:bg-gray-100"
              placeholder="admin"
            />
          </div>

          <button
            type="submit"
            disabled={loading}
            className="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 disabled:bg-blue-400 disabled:cursor-not-allowed"
          >
            {loading ? (
              <>
                <svg className="animate-spin -ml-1 mr-3 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                  <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4"></circle>
                  <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                Giriş yapılıyor...
              </>
            ) : (
              'Giriş Yap'
            )}
          </button>
        </form>
      </div>
    </div>
  )
}

export default AdminLogin

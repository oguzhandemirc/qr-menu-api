import { useState, useEffect } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'react-toastify'

const AdminDashboard = () => {
  const [user, setUser] = useState(null)
  const navigate = useNavigate()

  useEffect(() => {
    // Kullanıcı bilgilerini al
    const savedUser = localStorage.getItem('admin_user')
    if (savedUser) {
      setUser(JSON.parse(savedUser))
    }

    // Token kontrolü
    const token = localStorage.getItem('admin_token')
    if (!token) {
      navigate('/admin')
      return
    }
  }, [navigate])

  const handleLogout = () => {
    localStorage.removeItem('admin_token')
    localStorage.removeItem('admin_user')
    toast.info('Çıkış yapıldı')
    navigate('/admin')
  }

  const menuItems = [
    {
      title: 'Kullanıcı Yönetimi',
      description: 'Kullanıcıları görüntüle, ekle, düzenle ve sil',
      icon: '👥',
      color: 'blue',
      path: '/admin/users'
    },
    {
      title: 'Kategori Yönetimi',
      description: 'Kategorileri yönet ve düzenle',
      icon: '📁',
      color: 'green',
      path: '/admin/categories'
    },
    {
      title: 'Ürün Yönetimi',
      description: 'Ürünleri ekle, düzenle ve yönet',
      icon: '🍽️',
      color: 'purple',
      path: '/admin/products'
    }
  ]

  const getColorClasses = (color) => {
    const colors = {
      blue: 'bg-blue-50 border-blue-200 hover:bg-blue-100',
      green: 'bg-green-50 border-green-200 hover:bg-green-100',
      purple: 'bg-purple-50 border-purple-200 hover:bg-purple-100'
    }
    return colors[color] || colors.blue
  }

  return (
    <div className="min-h-screen bg-gray-100">
      {/* Header */}
      <div className="bg-white shadow">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div className="flex justify-between items-center py-4">
            <div>
              <h1 className="text-2xl font-bold text-gray-900">Admin Dashboard</h1>
              <p className="text-gray-600">Hoş geldiniz, {user?.full_name || user?.username}</p>
            </div>
            <button
              onClick={handleLogout}
              className="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-md text-sm font-medium transition-colors"
            >
              Çıkış Yap
            </button>
          </div>
        </div>
      </div>

      {/* Main Content */}
      <div className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div className="text-center mb-8">
          <h2 className="text-3xl font-bold text-gray-900 mb-2">Yönetim Paneli</h2>
          <p className="text-gray-600">Aşağıdaki seçeneklerden birini seçin</p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          {menuItems.map((item, index) => {
            const isUserManagement = item.path === '/admin/users'
            const hasPermission = user?.role === 'ana_hesap'
            
            return (
              <button
                key={index}
                onClick={() => {
                  if (isUserManagement && !hasPermission) {
                    toast.error('Bu sayfaya erişim yetkiniz yok!')
                    return
                  }
                  navigate(item.path)
                }}
                className={`${getColorClasses(item.color)} p-6 rounded-lg border-2 transition-all duration-200 transform hover:scale-105 text-left relative ${
                  isUserManagement && !hasPermission ? 'opacity-75 cursor-not-allowed' : ''
                }`}
                disabled={isUserManagement && !hasPermission}
              >
                <div className="text-4xl mb-4 flex items-center justify-between">
                  <span>{item.icon}</span>
                  {isUserManagement && !hasPermission && (
                    <span className="text-2xl text-gray-500">🔒</span>
                  )}
                </div>
                <h3 className="text-xl font-semibold text-gray-900 mb-2 flex items-center">
                  {item.title}
                  {isUserManagement && !hasPermission && (
                    <span className="ml-2 text-sm text-gray-500">(Kilitli)</span>
                  )}
                </h3>
                <p className="text-gray-600 text-sm">{item.description}</p>
              </button>
            )
          })}
        </div>
      </div>
    </div>
  )
}

export default AdminDashboard

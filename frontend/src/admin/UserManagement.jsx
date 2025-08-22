import { useState, useEffect } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'react-toastify'
import { usersAPI } from '../services/api'

const UserManagement = () => {
  const [users, setUsers] = useState([])
  const [loading, setLoading] = useState(true)
  const [showModal, setShowModal] = useState(false)
  const [editingUser, setEditingUser] = useState(null)
  const [formData, setFormData] = useState({
    username: '',
    email: '',
    password: '',
    full_name: '',
    role: 'ana_hesap'
  })
  const [deleteModal, setDeleteModal] = useState({ show: false, user: null, type: null })
  const navigate = useNavigate()

  useEffect(() => {
    // Token kontrolü
    const token = localStorage.getItem('admin_token')
    if (!token) {
      navigate('/admin')
      return
    }

    // Ana hesap kontrolü
    const adminUser = JSON.parse(localStorage.getItem('admin_user') || '{}')
    if (adminUser.role !== 'ana_hesap') {
      toast.error('Bu sayfaya erişim yetkiniz yok!')
      navigate('/admin/dashboard')
      return
    }

    loadUsers()
  }, [navigate])

  const loadUsers = async () => {
    try {
      setLoading(true)
      const response = await usersAPI.getAll()
      setUsers(response.data || [])
    } catch (error) {
      console.error('Kullanıcılar yüklenemedi:', error)
      toast.error('Kullanıcılar yüklenemedi')
    } finally {
      setLoading(false)
    }
  }

  const handleCreate = () => {
    setEditingUser(null)
    setFormData({
      username: '',
      email: '',
      password: '',
      full_name: '',
      role: 'editor'
    })
    setShowModal(true)
  }

  const handleEdit = (user) => {
    setEditingUser(user)
    setFormData({
      username: user.username,
      email: user.email,
      password: '',
      full_name: user.full_name || '',
      role: user.role
    })
    setShowModal(true)
  }

  const handleSubmit = async (e) => {
    e.preventDefault()

    try {
      if (editingUser) {
        // Düzenleme
        const updateData = { ...formData }
        if (!updateData.password) {
          delete updateData.password // Boş şifre gönderme
        }
        delete updateData.username // Username düzenlenemez
        
        await usersAPI.update(editingUser.id, updateData)
        toast.success('Kullanıcı başarıyla güncellendi!')
      } else {
        // Yeni kullanıcı oluşturma
        await usersAPI.create(formData)
        toast.success('Kullanıcı başarıyla oluşturuldu!')
      }
      
      setShowModal(false)
      loadUsers()
    } catch (error) {
      toast.error(error.response?.data?.message || 'İşlem başarısız')
    }
  }

  const handleDeactivateClick = (user) => {
    setDeleteModal({ show: true, user, type: 'deactivate' })
  }

  const handleActivateClick = (user) => {
    setDeleteModal({ show: true, user, type: 'activate' })
  }

  const handleDeleteClick = (user) => {
    setDeleteModal({ show: true, user, type: 'delete' })
  }

  const handleDeleteConfirm = async () => {
    const user = deleteModal.user
    const type = deleteModal.type
    
    try {
      if (type === 'deactivate') {
        await usersAPI.deactivate(user.id)
        toast.success('Kullanıcı başarıyla pasif yapıldı!')
      } else if (type === 'activate') {
        await usersAPI.activate(user.id)
        toast.success('Kullanıcı başarıyla aktif yapıldı!')
      } else {
        // Önce audit logları sil, sonra kullanıcıyı sil
        try {
          await usersAPI.deleteAuditLogs(user.id)
        } catch (auditError) {
          console.warn('Audit logları silinemedi:', auditError)
          // Audit log silme hatası kritik değil, devam et
        }
        await usersAPI.deletePermanent(user.id)
        toast.success('Kullanıcı başarıyla tamamen silindi!')
      }
      setDeleteModal({ show: false, user: null, type: null })
      loadUsers()
    } catch (error) {
      console.error('Delete error:', error)
      const action = type === 'deactivate' ? 'Pasif yapma' : type === 'activate' ? 'Aktif yapma' : 'Tamamen silme'
      
      // Foreign key constraint hatası için özel mesaj
      if (error.response?.data?.message?.includes('foreign key constraint')) {
        toast.error('Bu kullanıcıya ait kayıtlar olduğu için silinemiyor. Önce pasif yapmayı deneyin.')
      } else {
        toast.error(error.response?.data?.message || `${action} işlemi başarısız`)
      }
      
      setDeleteModal({ show: false, user: null, type: null })
    }
  }

  const getRoleBadge = (role, isActive = true) => {
    const badges = {
      yonetici_hesap: 'bg-red-100 text-red-800',
      ana_hesap: 'bg-blue-100 text-blue-800'
    }
    const colors = badges[role] || 'bg-gray-100 text-gray-800'
    const labels = {
      yonetici_hesap: 'Yönetici Hesap',
      ana_hesap: 'Ana Hesap'
    }
    
    return (
      <div className="flex items-center space-x-2">
        <span className={`px-2 py-1 text-xs font-medium rounded-full ${colors}`}>
          {labels[role] || role}
        </span>
        {!isActive && (
          <span className="px-2 py-1 text-xs font-medium rounded-full bg-red-100 text-red-700 border border-red-300">
            ⚠️ PASİF
          </span>
        )}
      </div>
    )
  }

  // Kullanıcının aktif olup olmadığını kontrol eden yardımcı fonksiyon
  const isUserActive = (user) => {
    return user.is_active !== false && user.is_active !== 0 && user.is_active !== '0'
  }

  if (loading) {
    return (
      <div className="min-h-screen bg-gray-100 flex items-center justify-center">
        <div className="text-center">
          <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
          <p className="text-gray-600">Yükleniyor...</p>
        </div>
      </div>
    )
  }

  return (
    <div className="min-h-screen bg-gray-100">
      {/* Header */}
      <div className="bg-white shadow">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div className="flex justify-between items-center py-4">
            <div className="flex items-center space-x-4">
              <button
                onClick={() => navigate('/admin/dashboard')}
                className="text-gray-600 hover:text-gray-900"
              >
                ← Geri
              </button>
              <div>
                <h1 className="text-2xl font-bold text-gray-900">Kullanıcı Yönetimi</h1>
                <p className="text-gray-600">Kullanıcıları görüntüle ve yönet</p>
              </div>
            </div>
            <button
              onClick={handleCreate}
              className="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md text-sm font-medium transition-colors"
            >
              + Yeni Kullanıcı
            </button>
          </div>
        </div>
      </div>



      {/* Main Content */}
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div className="bg-white shadow rounded-lg">
          <div className="px-6 py-4 border-b border-gray-200">
            <h3 className="text-lg font-medium text-gray-900">
              Kullanıcılar ({users.length})
            </h3>
          </div>

          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-gray-200">
              <thead className="bg-gray-50">
                <tr>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Kullanıcı
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Email
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Rol
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Oluşturulma
                  </th>
                  <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                    İşlemler
                  </th>
                </tr>
              </thead>
              <tbody className="bg-white divide-y divide-gray-200">
                                {users.map((user) => (
                  <tr key={user.id} className={`hover:bg-gray-50 ${!isUserActive(user) ? 'bg-red-50 border-l-4 border-red-400' : ''}`}>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div>
                        <div className="text-sm font-medium text-gray-900">
                          {user.full_name || user.username}
                        </div>
                        <div className="text-sm text-gray-500">@{user.username}</div>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                      {user.email}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      {getRoleBadge(user.role, isUserActive(user))}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                      {user.created_at ? new Date(user.created_at).toLocaleDateString('tr-TR') : '-'}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                      <div className="flex items-center justify-end space-x-2">
                        <button
                          onClick={() => handleEdit(user)}
                          className="text-blue-600 hover:text-blue-900 px-2 py-1 rounded hover:bg-blue-50"
                        >
                          Düzenle
                        </button>
                        {user.role !== 'ana_hesap' && (
                          <>
                            {isUserActive(user) ? (
                              <>
                                <button
                                  onClick={() => handleDeactivateClick(user)}
                                  className="text-orange-600 hover:text-orange-900 px-2 py-1 rounded hover:bg-orange-50"
                                >
                                  Pasif Yap
                                </button>
                                <button
                                  onClick={() => handleDeleteClick(user)}
                                  className="text-red-600 hover:text-red-900 px-2 py-1 rounded hover:bg-red-50"
                                >
                                  Tamamen Sil
                                </button>
                              </>
                            ) : (
                              <>
                                <button
                                  onClick={() => handleActivateClick(user)}
                                  className="text-green-600 hover:text-green-900 px-2 py-1 rounded hover:bg-green-50"
                                >
                                  Aktif Yap
                                </button>
                                <button
                                  onClick={() => handleDeleteClick(user)}
                                  className="text-red-600 hover:text-red-900 px-2 py-1 rounded hover:bg-red-50"
                                >
                                  Tamamen Sil
                                </button>
                              </>
                            )}
                          </>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {users.length === 0 && (
            <div className="text-center py-12">
              <div className="text-gray-400 text-4xl mb-4">👥</div>
              <p className="text-gray-500">Henüz kullanıcı yok</p>
            </div>
          )}
        </div>
      </div>

      {/* Modal */}
      {showModal && (
        <div className="fixed inset-0 backdrop-blur-sm overflow-y-auto h-full w-full z-50">
          <div className="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div className="mt-3">
              <h3 className="text-lg font-medium text-gray-900 mb-4">
                {editingUser ? 'Kullanıcı Düzenle' : 'Yeni Kullanıcı Ekle'}
              </h3>
              
              <form onSubmit={handleSubmit} className="space-y-4">
                <div>
                  <label className="block text-sm font-medium text-gray-700">Kullanıcı Adı</label>
                  <input
                    type="text"
                    value={formData.username}
                    onChange={(e) => setFormData({...formData, username: e.target.value})}
                    required
                    disabled={editingUser} // Username düzenlenemez
                    className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 disabled:bg-gray-100"
                  />
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700">Email</label>
                  <input
                    type="email"
                    value={formData.email}
                    onChange={(e) => setFormData({...formData, email: e.target.value})}
                    required
                    className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                  />
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700">Ad Soyad</label>
                  <input
                    type="text"
                    value={formData.full_name}
                    onChange={(e) => setFormData({...formData, full_name: e.target.value})}
                    className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                  />
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700">
                    Şifre {editingUser && '(boş bırakın değiştirmek istemiyorsanız)'}
                  </label>
                  <input
                    type="password"
                    value={formData.password}
                    onChange={(e) => setFormData({...formData, password: e.target.value})}
                    required={!editingUser}
                    className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                  />
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700">Rol</label>
                                  <select
                  value={formData.role}
                  onChange={(e) => setFormData({...formData, role: e.target.value})}
                  className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
                >
                  <option value="ana_hesap">Ana Hesap</option>
                  <option value="yonetici_hesap">Yönetici Hesap</option>
                </select>
                </div>

                <div className="flex justify-end space-x-3 pt-4">
                  <button
                    type="button"
                    onClick={() => setShowModal(false)}
                    className="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-200 border border-gray-300 rounded-md hover:bg-gray-300"
                  >
                    İptal
                  </button>
                  <button
                    type="submit"
                    className="px-4 py-2 text-sm font-medium text-white bg-blue-600 border border-transparent rounded-md hover:bg-blue-700"
                  >
                    {editingUser ? 'Güncelle' : 'Oluştur'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      )}

      {/* Delete Confirmation Modal */}
      {deleteModal.show && (
        <div className="fixed inset-0 backdrop-blur-sm overflow-y-auto h-full w-full z-50">
          <div className="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div className="mt-3 text-center">
                                            <div className={`mx-auto flex items-center justify-center h-12 w-12 rounded-full mb-4 ${
                deleteModal.type === 'deactivate' ? 'bg-orange-100' : 
                deleteModal.type === 'activate' ? 'bg-green-100' : 'bg-red-100'
              }`}>
                <svg className={`h-6 w-6 ${
                  deleteModal.type === 'deactivate' ? 'text-orange-600' : 
                  deleteModal.type === 'activate' ? 'text-green-600' : 'text-red-600'
                }`} fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  {deleteModal.type === 'activate' ? (
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M5 13l4 4L19 7" />
                  ) : (
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z" />
                  )}
                </svg>
              </div>

              <h3 className="text-lg font-medium text-gray-900 mb-2">
                {deleteModal.type === 'deactivate' ? 'Kullanıcıyı Pasif Yap' : 
                 deleteModal.type === 'activate' ? 'Kullanıcıyı Aktif Yap' : 'Kullanıcıyı Tamamen Sil'}
              </h3>

                              <p className="text-sm text-gray-500 mb-6">
                  <span className="font-medium">{deleteModal.user?.username}</span> kullanıcısını
                  {deleteModal.type === 'deactivate'
                    ? ' pasif yapmak istediğinizden emin misiniz? Kullanıcı giriş yapamayacak ama veriler korunacak.'
                    : deleteModal.type === 'activate'
                    ? ' aktif yapmak istediğinizden emin misiniz? Kullanıcı tekrar giriş yapabilecek.'
                    : ' tamamen silmek istediğinizden emin misiniz? Bu işlem geri alınamaz ve tüm kayıtları silinecek.'
                  }
                </p>
              
              <div className="flex justify-center space-x-3">
                <button
                  onClick={() => setDeleteModal({ show: false, user: null })}
                  className="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-200 border border-gray-300 rounded-md hover:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-gray-500"
                >
                  İptal
                </button>
                                <button
                  onClick={handleDeleteConfirm}
                  className={`px-4 py-2 text-sm font-medium text-white border border-transparent rounded-md focus:outline-none ${
                    deleteModal.type === 'deactivate'
                      ? 'bg-orange-600 hover:bg-orange-700 focus:ring-2 focus:ring-orange-500'
                      : deleteModal.type === 'activate'
                      ? 'bg-green-600 hover:bg-green-700 focus:ring-2 focus:ring-green-500'
                      : 'bg-red-600 hover:bg-red-700 focus:ring-2 focus:ring-red-500'
                  }`}
                >
                  {deleteModal.type === 'deactivate' ? 'Pasif Yap' : 
                   deleteModal.type === 'activate' ? 'Aktif Yap' : 'Tamamen Sil'}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}

export default UserManagement

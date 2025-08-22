import { useEffect, useMemo, useState, useCallback } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'react-toastify'
import { categoriesAPI, uploadAPI } from '../services/api'
import { 
  FiEdit, 
  FiTrash2, 
  FiPlay, 
  FiPause, 
  FiUsers, 
  FiUserCheck, 
  FiFolder, 
  FiFolderPlus,
  FiEye,
  FiEyeOff,
  FiMove
} from 'react-icons/fi'
import {
  DndContext,
  closestCenter,
  KeyboardSensor,
  PointerSensor,
  useSensor,
  useSensors,
} from '@dnd-kit/core'
import {
  SortableContext,
  sortableKeyboardCoordinates,
  verticalListSortingStrategy,
} from '@dnd-kit/sortable'
import {
  useSortable,
} from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'

// Sürüklenebilir kategori bileşeni
const SortableCategoryItem = ({ node, depth = 0, onEdit, onActivate, onDeactivate, onActivateWithChildren, onDeactivateWithChildren, onDelete, user, onOrderChange }) => {
  const {
    attributes,
    listeners,
    setNodeRef,
    transform,
    transition,
    isDragging,
  } = useSortable({ id: node.id })

  const style = {
    transform: CSS.Transform.toString(transform),
    transition,
    opacity: isDragging ? 0.5 : 1,
  }

  return (
    <li 
      ref={setNodeRef} 
      style={style} 
      className={`border rounded p-3 ${(Number(node.is_active) === 1 || node.is_active === true) ? 'bg-white' : 'bg-gray-100'} ${isDragging ? 'shadow-lg' : ''}`}
    >
      <div className="flex items-start justify-between">
        <div className="flex-1">
          <div className="font-medium text-gray-900 flex items-center gap-2">
            <button
              {...attributes}
              {...listeners}
              className="p-1 hover:bg-gray-100 rounded cursor-grab active:cursor-grabbing"
              title="Sürükle"
            >
              <FiMove size={16} className="text-gray-400" />
            </button>
            {(Number(node.show_image) === 1 || node.show_image === true) && node.image_url ? (
              <img src={node.image_url} alt={node.name} className="h-8 w-8 object-cover rounded border" />
            ) : null}
            <span>{node.name}</span>
            {depth > 0 && (
              <span className="text-xs text-gray-400 bg-gray-100 px-2 py-1 rounded flex items-center gap-1">
                <FiFolderPlus size={10} />
                Alt Kategori
              </span>
            )}
          </div>
          {node.description && (
            <div className="text-sm text-gray-600">{node.description}</div>
          )}
          {node.parent_name && (
            <div className="text-xs text-gray-500">Üst: {node.parent_name}</div>
          )}
          <div className="text-xs text-gray-400 mt-1 flex flex-wrap gap-2">
            {(Number(node.show_image) === 1 || node.show_image === true) ? (
              <span className="inline-flex items-center gap-1 text-green-600">
                <FiEye size={14} />
                Resim: Gösteriliyor
              </span>
            ) : (
              <span className="inline-flex items-center gap-1 text-gray-500">
                <FiEyeOff size={14} />
                Resim: Gizli
              </span>
            )}
            {(Number(node.is_active) === 1 || node.is_active === true) ? (
              <span className="inline-flex items-center gap-1 text-green-600">
                <FiUserCheck size={14} />
                Aktif
              </span>
            ) : (
              <span className="inline-flex items-center gap-1 text-red-600">
                <FiPause size={14} />
                Pasif
              </span>
            )}
          </div>
        </div>
        <div className="flex gap-1 ml-4 flex-wrap">
          <button
            onClick={() => onEdit(node)}
            className="px-2 py-1 text-xs bg-yellow-600 hover:bg-yellow-700 text-white rounded flex items-center gap-1"
            title="Düzenle"
          >
            <FiEdit size={14} />
          </button>
          
          {(Number(node.is_active) === 1 || node.is_active === true) ? (
            <div className="flex gap-1">
              <button
                onClick={() => onDeactivate(node)}
                className="px-2 py-1 text-xs bg-orange-600 hover:bg-orange-700 text-white rounded flex items-center gap-1"
                title="Pasif Yap"
              >
                <FiPause size={14} />
              </button>
              <button
                onClick={() => onDeactivateWithChildren(node)}
                className="px-2 py-1 text-xs bg-red-600 hover:bg-red-700 text-white rounded flex items-center gap-1"
                title="Toptan Pasif Yap (Alt kategoriler dahil)"
              >
                <FiUsers size={14} />
                <FiPause size={12} />
              </button>
            </div>
          ) : (
            <div className="flex gap-1">
              <button
                onClick={() => onActivate(node)}
                className="px-2 py-1 text-xs bg-green-600 hover:bg-green-700 text-white rounded flex items-center gap-1"
                title="Aktif Yap"
              >
                <FiPlay size={14} />
              </button>
              <button
                onClick={() => onActivateWithChildren(node)}
                className="px-2 py-1 text-xs bg-blue-600 hover:bg-blue-700 text-white rounded flex items-center gap-1"
                title="Toptan Aktif Yap (Alt kategoriler dahil)"
              >
                <FiUsers size={14} />
                <FiPlay size={12} />
              </button>
            </div>
          )}
          
          {user?.role === 'ana_hesap' ? (
            <button
              onClick={() => onDelete(node)}
              className="px-2 py-1 text-xs bg-red-600 hover:bg-red-700 text-white rounded flex items-center gap-1"
              title="Sil"
            >
              <FiTrash2 size={14} />
            </button>
          ) : (
            <button
              disabled
              className="px-2 py-1 text-xs bg-gray-400 text-white rounded cursor-not-allowed flex items-center gap-1"
              title="Bu işlem için Ana Hesap yetkisi gerekli"
            >
              <FiTrash2 size={14} />
            </button>
          )}
        </div>
      </div>
      {Array.isArray(node.children) && node.children.length > 0 && (
        <div className="mt-3">
          <SortableCategoryList 
            nodes={node.children} 
            depth={depth + 1}
            onEdit={onEdit}
            onActivate={onActivate}
            onDeactivate={onDeactivate}
            onActivateWithChildren={onActivateWithChildren}
            onDeactivateWithChildren={onDeactivateWithChildren}
            onDelete={onDelete}
            user={user}
            onOrderChange={onOrderChange}
            parentId={node.id}
          />
        </div>
      )}
    </li>
  )
}

// Sürüklenebilir kategori listesi bileşeni
const SortableCategoryList = ({ nodes, depth = 0, onEdit, onActivate, onDeactivate, onActivateWithChildren, onDeactivateWithChildren, onDelete, user, onOrderChange, parentId = null }) => {
  const sensors = useSensors(
    useSensor(PointerSensor),
    useSensor(KeyboardSensor, {
      coordinateGetter: sortableKeyboardCoordinates,
    })
  )

  const handleDragEnd = async (event) => {
    const { active, over } = event

    if (active && over && active.id !== over.id) {
      try {
        // Yeni sıralamayı hesapla
        const oldIndex = nodes.findIndex(node => node.id === active.id)
        const newIndex = nodes.findIndex(node => node.id === over.id)
        
        if (oldIndex === -1 || newIndex === -1) return
        
        // Yeni sıralama dizisini oluştur
        const newOrder = [...nodes]
        const [movedItem] = newOrder.splice(oldIndex, 1)
        newOrder.splice(newIndex, 0, movedItem)
        
        // sort_order değerlerini güncelle
        const orderData = newOrder.map((node, index) => ({
          id: node.id,
          sort_order: index + 1
        }))
        
        // Backend'e gönder
        await categoriesAPI.updateOrder(orderData, parentId)
        toast.success('Sıralama güncellendi')
        
        // Kategorileri yeniden yükle
        if (onOrderChange) {
          onOrderChange()
        }
      } catch (error) {
        console.error('Sıralama güncelleme hatası:', error)
        toast.error('Sıralama güncellenemedi')
      }
    }
  }

  return (
    <DndContext
      sensors={sensors}
      collisionDetection={closestCenter}
      onDragEnd={handleDragEnd}
    >
      <SortableContext items={nodes.map(node => node.id)} strategy={verticalListSortingStrategy}>
        <ul className={`space-y-2 ${depth > 0 ? 'ml-6 border-l-2 border-gray-200 pl-4' : ''}`}>
          {nodes.map((node) => (
            <SortableCategoryItem
              key={node.id}
              node={node}
              depth={depth}
              onEdit={onEdit}
              onActivate={onActivate}
              onDeactivate={onDeactivate}
              onActivateWithChildren={onActivateWithChildren}
              onDeactivateWithChildren={onDeactivateWithChildren}
              onDelete={onDelete}
              user={user}
              onOrderChange={onOrderChange}
            />
          ))}
        </ul>
      </SortableContext>
    </DndContext>
  )
}

const CategoryManagement = () => {
  const navigate = useNavigate()
  const [loading, setLoading] = useState(false)
  const [categories, setCategories] = useState([])
  const [uploadInfo, setUploadInfo] = useState(null)
  const [user, setUser] = useState(null)
  const [form, setForm] = useState({
    name: '',
    description: '',
    parent_id: '',
    image_url: '',
    show_image: true,
    is_active: true
  })
  const [editOpen, setEditOpen] = useState(false)
  const [editId, setEditId] = useState(null)
  const [editForm, setEditForm] = useState({
    name: '',
    description: '',
    parent_id: '',
    sort_order: 0,
    image_url: '',
    show_image: true,
    is_active: true
  })
  const [deleteOpen, setDeleteOpen] = useState(false)
  const [deleteId, setDeleteId] = useState(null)
  const [deleteCategory, setDeleteCategory] = useState(null)
  const [deleteType, setDeleteType] = useState('soft') // 'soft' or 'permanent'
  const [cascadeDelete, setCascadeDelete] = useState(false)
  const [selectedFile, setSelectedFile] = useState(null)
  const [selectedEditFile, setSelectedEditFile] = useState(null)
  const [imagePreview, setImagePreview] = useState('')
  const [editImagePreview, setEditImagePreview] = useState('')

  const token = useMemo(() => localStorage.getItem('admin_token'), [])

  useEffect(() => {
    if (!token) {
      navigate('/admin')
      return
    }
    
    // Kullanıcı bilgilerini al
    const savedUser = localStorage.getItem('admin_user')
    if (savedUser) {
      setUser(JSON.parse(savedUser))
    }
    
    fetchCategories()
    fetchUploadInfo()
  }, [navigate, token])

  const fetchCategories = useCallback(async () => {
    setLoading(true)
    try {
      const res = await categoriesAPI.getAll()
      setCategories(res.data || [])
    } catch {
      toast.error('Kategoriler yüklenemedi')
    } finally {
      setLoading(false)
    }
  }, [])

  const fetchUploadInfo = async () => {
    try {
      const res = await uploadAPI.getInfo()
      setUploadInfo(res.data)
    } catch {
      console.error('Upload bilgileri yüklenemedi')
    }
  }

  const handleChange = (e) => {
    const { name, type, value, checked } = e.target
    setForm((prev) => ({ ...prev, [name]: type === 'checkbox' ? checked : value }))
  }

  const handleFileChange = (e, isEdit = false) => {
    const file = e.target.files[0]
    if (!file) return

    // Dosya boyutu kontrolü
    if (uploadInfo && file.size > uploadInfo.max_size) {
      toast.error(`Dosya boyutu ${uploadInfo.max_size_mb}MB'dan büyük olamaz`)
      return
    }

    // Dosya tipi kontrolü
    if (uploadInfo && !uploadInfo.types.includes(file.type)) {
      toast.error(`Desteklenmeyen dosya tipi. Desteklenen: ${uploadInfo.extensions.join(', ')}`)
      return
    }

    // Dosyayı sakla ve önizleme oluştur
    const reader = new FileReader()
    reader.onload = (event) => {
      if (isEdit) {
        setSelectedEditFile(file)
        setEditImagePreview(event.target.result)
      } else {
        setSelectedFile(file)
        setImagePreview(event.target.result)
      }
    }
    reader.readAsDataURL(file)
  }

  const uploadImageFile = async (file, categoryId) => {
    const uploadRes = await categoriesAPI.uploadImage(categoryId, file)
    return uploadRes.data.file_url
  }

  const handleCreate = async (e) => {
    e.preventDefault()
    if (!form.name.trim()) {
      toast.error('Kategori adı zorunludur')
      return
    }
    setLoading(true)
    try {
      // Önce kategoriyi oluştur
      const payload = {
        name: form.name.trim(),
        description: form.description?.trim() || '',
        parent_id: form.parent_id ? Number(form.parent_id) : null,

        image_url: form.image_url?.trim() || '',
        show_image: form.show_image ? 1 : 0,
        is_active: form.is_active ? 1 : 0
      }
      const createRes = await categoriesAPI.create(payload)
      const categoryId = createRes.data.id

      // Eğer dosya seçilmişse resmi yükle
      if (selectedFile) {
        try {
          const imageUrl = await uploadImageFile(selectedFile, categoryId)
          // Kategoriyi resim URL'si ile güncelle
          await categoriesAPI.update(categoryId, { image_url: imageUrl })
        } catch (error) {
          console.error('Resim yükleme hatası:', error)
          toast.warning('Kategori oluşturuldu ama resim yüklenemedi')
        }
      }

      toast.success('Kategori oluşturuldu')
      setForm({ name: '', description: '', parent_id: '', image_url: '', show_image: true, is_active: true })
      setSelectedFile(null)
      setImagePreview('')
      // Dosya input'unu temizle
      const fileInput = document.getElementById('file-input-new')
      if (fileInput) fileInput.value = ''
      fetchCategories()
    } catch (error) {
      const msg = error.response?.data?.message || 'Kategori oluşturulamadı'
      toast.error(msg)
    } finally {
      setLoading(false)
    }
  }

  const handleDeleteClick = (node) => {
    // Yetki kontrolü - sadece ana_hesap silebilir
    if (user?.role !== 'ana_hesap') {
      toast.error('Bu işlem için Ana Hesap yetkisi gerekli')
      return
    }

    setDeleteId(node.id)
    setDeleteCategory(node)
    setDeleteType('soft')
    setCascadeDelete(false)
    setDeleteOpen(true)
  }

  const handleActivateClick = async (node) => {
    setLoading(true)
    try {
      await categoriesAPI.activate(node.id)
      toast.success('Kategori aktif yapıldı')
      fetchCategories()
    } catch (error) {
      const msg = error.response?.data?.message || 'Kategori aktif yapılamadı'
      toast.error(msg)
    } finally {
      setLoading(false)
    }
  }

  const handleDeactivateClick = async (node) => {
    setLoading(true)
    try {
      await categoriesAPI.deactivate(node.id)
      toast.success('Kategori pasif yapıldı')
      fetchCategories()
    } catch (error) {
      const msg = error.response?.data?.message || 'Kategori pasif yapılamadı'
      toast.error(msg)
    } finally {
      setLoading(false)
    }
  }

  const handleActivateWithChildren = async (node) => {
    setLoading(true)
    try {
      await categoriesAPI.activateWithChildren(node.id)
      toast.success('Kategori ve tüm alt kategoriler/ürünler aktif yapıldı')
      fetchCategories()
    } catch (error) {
      const msg = error.response?.data?.message || 'Toptan aktif yapma başarısız'
      toast.error(msg)
    } finally {
      setLoading(false)
    }
  }

  const handleDeactivateWithChildren = async (node) => {
    setLoading(true)
    try {
      await categoriesAPI.deactivateWithChildren(node.id)
      toast.success('Kategori ve tüm alt kategoriler/ürünler pasif yapıldı')
      fetchCategories()
    } catch (error) {
      const msg = error.response?.data?.message || 'Toptan pasif yapma başarısız'
      toast.error(msg)
    } finally {
      setLoading(false)
    }
  }

  const handleDeleteConfirm = async () => {
    setLoading(true)
    try {
      if (deleteType === 'permanent') {
        await categoriesAPI.deletePermanent(deleteId, cascadeDelete)
        toast.success('Kategori kalıcı olarak silindi')
      } else {
        await categoriesAPI.delete(deleteId, cascadeDelete)
        toast.success('Kategori pasif yapıldı')
      }
      setDeleteOpen(false)
      setDeleteId(null)
      setDeleteCategory(null)
      setDeleteType('soft')
      setCascadeDelete(false)
      fetchCategories()
    } catch (error) {
      const msg = error.response?.data?.message || 'Kategori silinemedi'
      toast.error(msg)
    } finally {
      setLoading(false)
    }
  }

  const handleOpenEdit = (node) => {
    setEditId(node.id)
    setEditForm({
      name: node.name || '',
      description: node.description || '',
      parent_id: node.parent_id || '',

      image_url: node.image_url || '',
      show_image: node.show_image !== undefined ? (Number(node.show_image) === 1 || node.show_image === true) : true,
      is_active: node.is_active !== undefined ? (Number(node.is_active) === 1 || node.is_active === true) : true
    })
    setEditOpen(true)
  }

  const handleEditChange = (e) => {
    const { name, type, value, checked } = e.target
    setEditForm((prev) => ({ ...prev, [name]: type === 'checkbox' ? checked : value }))
  }

  const handleUpdate = async (e) => {
    e.preventDefault()
    if (!editForm.name.trim()) {
      toast.error('Kategori adı zorunludur')
      return
    }
    setLoading(true)
    try {
      let imageUrl = editForm.image_url

      // Eğer yeni dosya seçilmişse resmi yükle
      if (selectedEditFile) {
        try {
          imageUrl = await uploadImageFile(selectedEditFile, editId)
        } catch (error) {
          console.error('Resim yükleme hatası:', error)
          toast.warning('Kategori güncellenecek ama resim yüklenemedi')
        }
      }

      const payload = {
        name: editForm.name.trim(),
        description: editForm.description?.trim() || '',
        parent_id: editForm.parent_id ? Number(editForm.parent_id) : null,

        image_url: imageUrl?.trim() || '',
        show_image: editForm.show_image ? 1 : 0,
        is_active: editForm.is_active ? 1 : 0
      }
      await categoriesAPI.update(editId, payload)
      toast.success('Kategori güncellendi')
      setEditOpen(false)
      setEditId(null)
      setSelectedEditFile(null)
      setEditImagePreview('')
      // Düzenleme modalındaki dosya input'unu temizle
      const editFileInput = document.getElementById('file-input-edit')
      if (editFileInput) editFileInput.value = ''
      fetchCategories()
    } catch (error) {
      const msg = error.response?.data?.message || 'Kategori güncellenemedi'
      toast.error(msg)
    } finally {
      setLoading(false)
    }
  }

  const flattenCategoryOptions = (nodes, depth = 0, acc = []) => {
    if (!Array.isArray(nodes)) return acc
    nodes.forEach((node) => {
      acc.push({ id: node.id, label: `${'— '.repeat(depth)}${node.name}` })
      if (Array.isArray(node.children) && node.children.length > 0) {
        flattenCategoryOptions(node.children, depth + 1, acc)
      }
    })
    return acc
  }

  const renderTree = (nodes, depth = 0) => {
    if (!Array.isArray(nodes) || nodes.length === 0) return null
    
    return (
      <SortableCategoryList
        nodes={nodes}
        depth={depth}
        onEdit={handleOpenEdit}
        onActivate={handleActivateClick}
        onDeactivate={handleDeactivateClick}
        onActivateWithChildren={handleActivateWithChildren}
        onDeactivateWithChildren={handleDeactivateWithChildren}
        onDelete={handleDeleteClick}
        user={user}
        onOrderChange={fetchCategories}
        parentId={null}
      />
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
                <h1 className="text-2xl font-bold text-gray-900">Kategori Yönetimi</h1>
                <p className="text-gray-600">Kategorileri görüntüle ve yönet</p>
              </div>
            </div>
            <button
              onClick={() => navigate('/admin/dashboard')}
              className="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md text-sm font-medium transition-colors"
            >
              + Yeni Kategori
            </button>
          </div>
        </div>
      </div>

      {/* Main Content */}
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:gap-8">
          <div className="lg:col-span-1">
            <div className="bg-white border rounded p-4">
              <h2 className="text-lg font-semibold mb-3">Yeni Kategori</h2>
              <form onSubmit={handleCreate} className="space-y-4">
                <div>
                  <label className="block text-sm font-medium text-gray-700">Ad</label>
                  <input
                    type="text"
                    name="name"
                    value={form.name}
                    onChange={handleChange}
                    required
                    disabled={loading}
                    className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none"
                    placeholder="Örn: İçecekler"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-gray-700">Açıklama</label>
                  <textarea
                    name="description"
                    value={form.description}
                    onChange={handleChange}
                    disabled={loading}
                    className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none"
                    placeholder="Opsiyonel"
                    rows={3}
                  />
                </div>
                                <div>
                  <label className="block text-sm font-medium text-gray-700">Resim</label>
                  <div className="space-y-2">
                    <div className="relative">
                      <input
                        type="file"
                        accept={uploadInfo?.types?.join(',') || 'image/*'}
                        onChange={handleFileChange}
                        disabled={loading}
                        className="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                        id="file-input-new"
                      />
                      <label 
                        htmlFor="file-input-new"
                        className="mt-1 w-full px-3 py-2 border-2 border-dashed border-blue-300 rounded-md focus:outline-none focus:border-blue-500 bg-blue-50 hover:bg-blue-100 transition-colors cursor-pointer flex items-center justify-center min-h-[42px]"
                      >
                        <span className="text-blue-600 text-sm font-medium">
                          <span className="flex items-center gap-1">
                            <FiFolder size={14} />
                            {selectedFile ? selectedFile.name : 'Dosya Seç'}
                          </span>
                        </span>
                      </label>
                    </div>
                    {uploadInfo && (
                      <p className="text-xs text-gray-500">
                        Desteklenen: {uploadInfo.extensions.join(', ')} | 
                        Max: {uploadInfo.max_size_mb}MB
                      </p>
                    )}
                    {(imagePreview || form.image_url) ? (
                      <div className="mt-2">
                        <img src={imagePreview || form.image_url} alt="Önizleme" className="h-20 w-full object-cover rounded border" />
                      </div>
                    ) : null}
                  </div>
                </div>
                <div className="flex items-center justify-between gap-3">
                  <label className="text-sm font-medium text-gray-700">Resmi Göster</label>
                  <input
                    type="checkbox"
                    name="show_image"
                    checked={!!form.show_image}
                    onChange={handleChange}
                    disabled={loading}
                    className="h-5 w-5"
                  />
                </div>
                <div className="flex items-center justify-between gap-3">
                  <label className="text-sm font-medium text-gray-700">Aktif</label>
                  <input
                    type="checkbox"
                    name="is_active"
                    checked={!!form.is_active}
                    onChange={handleChange}
                    disabled={loading}
                    className="h-5 w-5"
                  />
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label className="block text-sm font-medium text-gray-700">Üst Kategori</label>
                    <select
                      name="parent_id"
                      value={form.parent_id}
                      onChange={handleChange}
                      disabled={loading}
                      className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none bg-white"
                    >
                      <option value="">(Yok)</option>
                      {flattenCategoryOptions(categories).map((opt) => (
                        <option key={opt.id} value={opt.id}>{opt.label}</option>
                      ))}
                    </select>
                  </div>

                </div>
                <button
                  type="submit"
                  disabled={loading}
                  className="w-full bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-md"
                >
                  {loading ? 'Kaydediliyor...' : 'Ekle'}
                </button>
              </form>
            </div>
          </div>

          <div className="lg:col-span-2">
            <div className="bg-white shadow rounded-lg">
              <div className="px-6 py-4 border-b border-gray-200">
                <div className="flex items-center justify-between">
                  <h3 className="text-lg font-medium text-gray-900">
                    Kategoriler ({categories.length})
                  </h3>
                  <button
                    onClick={fetchCategories}
                    disabled={loading}
                    className="text-sm px-3 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded"
                  >
                    Yenile
                  </button>
                </div>
              </div>
                          <div className="p-6">
                {loading && categories.length === 0 ? (
                  <div className="text-gray-600">Yükleniyor...</div>
                ) : (
                  <div className="space-y-2">
                    {Array.isArray(categories) && categories.length > 0 ? (
                      renderTree(categories)
                    ) : (
                      <div className="text-gray-600">Kategori bulunamadı</div>
                    )}
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>
      </div>

      {editOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
          <div className="absolute inset-0 bg-black opacity-40" onClick={() => setEditOpen(false)}></div>
          <div className="relative bg-white rounded-lg shadow-lg w-full max-w-lg mx-auto">
            <div className="px-4 py-3 border-b flex items-center justify-between">
              <h3 className="text-lg font-semibold">Kategori Düzenle</h3>
              <button onClick={() => setEditOpen(false)} className="text-gray-500 hover:text-gray-700">✕</button>
            </div>
            <form onSubmit={handleUpdate} className="p-4 space-y-4">
              <div>
                <label className="block text-sm font-medium text-gray-700">Ad</label>
                <input
                  type="text"
                  name="name"
                  value={editForm.name}
                  onChange={handleEditChange}
                  required
                  disabled={loading}
                  className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-gray-700">Açıklama</label>
                <textarea
                  name="description"
                  value={editForm.description}
                  onChange={handleEditChange}
                  disabled={loading}
                  className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none"
                  rows={3}
                />
              </div>
                            <div>
                <label className="block text-sm font-medium text-gray-700">Resim</label>
                <div className="space-y-2">
                  <div className="relative">
                    <input
                      type="file"
                      accept={uploadInfo?.types?.join(',') || 'image/*'}
                      onChange={(e) => handleFileChange(e, true)}
                      disabled={loading}
                      className="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                      id="file-input-edit"
                    />
                    <label 
                      htmlFor="file-input-edit"
                      className="mt-1 w-full px-3 py-2 border-2 border-dashed border-blue-300 rounded-md focus:outline-none focus:border-blue-500 bg-blue-50 hover:bg-blue-100 transition-colors cursor-pointer flex items-center justify-center min-h-[42px]"
                    >
                      <span className="text-blue-600 text-sm font-medium">
                        <span className="flex items-center gap-1">
                          <FiFolder size={14} />
                          {selectedEditFile ? selectedEditFile.name : 'Dosya Seç'}
                        </span>
                      </span>
                    </label>
                  </div>
                  {(editImagePreview || editForm.image_url) ? (
                    <div className="mt-2">
                      <img src={editImagePreview || editForm.image_url} alt="Önizleme" className="h-20 w-full object-cover rounded border" />
                    </div>
                  ) : null}
                </div>
              </div>
              <div className="flex items-center justify-between gap-3">
                <label className="text-sm font-medium text-gray-700">Resmi Göster</label>
                <input
                  type="checkbox"
                  name="show_image"
                  checked={!!editForm.show_image}
                  onChange={handleEditChange}
                  disabled={loading}
                  className="h-5 w-5"
                />
              </div>
              <div className="flex items-center justify-between gap-3">
                <label className="text-sm font-medium text-gray-700">Aktif</label>
                <input
                  type="checkbox"
                  name="is_active"
                  checked={!!editForm.is_active}
                  onChange={handleEditChange}
                  disabled={loading}
                  className="h-5 w-5"
                />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-sm font-medium text-gray-700">Üst Kategori</label>
                  <select
                    name="parent_id"
                    value={editForm.parent_id}
                    onChange={handleEditChange}
                    disabled={loading}
                    className="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none bg-white"
                  >
                    <option value="">(Yok)</option>
                    {flattenCategoryOptions(categories).filter((opt) => String(opt.id) !== String(editId)).map((opt) => (
                      <option key={opt.id} value={opt.id}>{opt.label}</option>
                    ))}
                  </select>
                </div>
           
           
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <button type="button" onClick={() => setEditOpen(false)} className="px-4 py-2 rounded border">İptal</button>
                <button type="submit" disabled={loading} className="px-4 py-2 rounded bg-blue-600 hover:bg-blue-700 text-white">
                  {loading ? 'Kaydediliyor...' : 'Kaydet'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Silme Modal */}
      {deleteOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
          <div className="absolute inset-0 bg-black opacity-40" onClick={() => setDeleteOpen(false)}></div>
          <div className="relative bg-white rounded-lg shadow-lg w-full max-w-md mx-auto">
            <div className="px-4 py-3 border-b flex items-center justify-between">
              <h3 className="text-lg font-semibold text-red-600">Kategori Sil</h3>
              <button onClick={() => setDeleteOpen(false)} className="text-gray-500 hover:text-gray-700">✕</button>
            </div>
            <div className="p-4">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center">
                  <span className="text-2xl">⚠️</span>
                </div>
                <div>
                  <h4 className="font-medium text-gray-900">Bu kategoriyi silmek istediğinize emin misiniz?</h4>
                  <p className="text-sm text-gray-600 mt-1">
                    <strong>"{deleteCategory?.name}"</strong> kategorisi {deleteType === 'permanent' ? 'kalıcı olarak silinecek' : 'pasif yapılacak'}.
                  </p>
                </div>
              </div>
              
              {deleteCategory?.description && (
                <div className="bg-gray-50 p-3 rounded mb-4">
                  <p className="text-sm text-gray-600">
                    <strong>Açıklama:</strong> {deleteCategory.description}
                  </p>
                </div>
              )}

              <div className="mb-4">
                <div className="flex items-center gap-3 mb-3">
                  <label className="text-sm font-medium text-gray-700">Silme Türü:</label>
                  <div className="flex gap-2">
                    <label className="flex items-center gap-1">
                      <input
                        type="radio"
                        name="deleteType"
                        value="soft"
                        checked={deleteType === 'soft'}
                        onChange={(e) => setDeleteType(e.target.value)}
                        className="text-blue-600"
                      />
                      <span className="text-sm">Pasif Yap (Soft Delete)</span>
                    </label>
                    <label className="flex items-center gap-1">
                      <input
                        type="radio"
                        name="deleteType"
                        value="permanent"
                        checked={deleteType === 'permanent'}
                        onChange={(e) => setDeleteType(e.target.value)}
                        className="text-red-600"
                      />
                      <span className="text-sm">Kalıcı Sil (Hard Delete)</span>
                    </label>
                  </div>
                </div>

                <div className="flex items-center gap-2">
                  <input
                    type="checkbox"
                    id="cascadeDelete"
                    checked={cascadeDelete}
                    onChange={(e) => setCascadeDelete(e.target.checked)}
                    className="h-4 w-4"
                  />
                  <label htmlFor="cascadeDelete" className="text-sm text-gray-700">
                    Alt kategorileri ve ürünleri de {deleteType === 'permanent' ? 'sil' : 'pasif yap'} (Cascade)
                  </label>
                </div>
              </div>
              
              <div className={`border rounded p-3 mb-4 ${deleteType === 'permanent' ? 'bg-red-50 border-red-200' : 'bg-yellow-50 border-yellow-200'}`}>
                <p className={`text-sm ${deleteType === 'permanent' ? 'text-red-800' : 'text-yellow-800'}`}>
                  ⚠️ {deleteType === 'permanent' ? 'Bu işlem geri alınamaz. Kategori tamamen silinecek.' : 'Kategori pasif yapılacak ve görünmeyecek.'}
                </p>
              </div>
              
              <div className="flex justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setDeleteOpen(false)}
                  className="px-4 py-2 rounded border border-gray-300 hover:bg-gray-50"
                >
                  İptal
                </button>
                <button
                  onClick={handleDeleteConfirm}
                  disabled={loading}
                  className={`px-4 py-2 rounded text-white disabled:opacity-50 ${
                    deleteType === 'permanent' 
                      ? 'bg-red-600 hover:bg-red-700' 
                      : 'bg-orange-600 hover:bg-orange-700'
                  }`}
                >
                  {loading ? 'İşleniyor...' : `Evet, ${deleteType === 'permanent' ? 'Sil' : 'Pasif Yap'}`}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}

export default CategoryManagement



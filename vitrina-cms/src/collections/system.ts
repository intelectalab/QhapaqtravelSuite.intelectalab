import type { CollectionConfig } from 'payload'
import { adminField, anyone, editorsAndUp, isAdmin, isLoggedIn } from '../access/roles'

export const Media: CollectionConfig = {
  slug: 'media',
  labels: { singular: 'Imagen', plural: 'Imágenes' },
  admin: { group: 'Blog' },
  access: { read: anyone, create: isLoggedIn, update: isLoggedIn, delete: editorsAndUp },
  upload: {
    mimeTypes: ['image/jpeg', 'image/png', 'image/webp', 'image/avif'],
    focalPoint: true,
    imageSizes: [
      { name: 'card', width: 640, height: 480, position: 'centre', formatOptions: { format: 'webp', options: { quality: 78 } } },
      { name: 'cover', width: 1600, height: 800, position: 'centre', formatOptions: { format: 'webp', options: { quality: 80 } } },
      { name: 'og', width: 1200, height: 630, position: 'centre', formatOptions: { format: 'jpeg', options: { quality: 82 } } },
    ],
    adminThumbnail: 'card',
  },
  fields: [
    { name: 'alt', type: 'text', required: true, localized: true, label: 'Texto alternativo', minLength: 8, admin: { description: 'Describe lo que se ve en la foto. No empieces con «imagen de».' } },
    { name: 'credit', type: 'text', label: 'Crédito', defaultValue: 'Archivo Rutas Libres' },
    { name: 'ownPhoto', type: 'checkbox', defaultValue: true, label: 'Foto propia o con licencia', required: true },
  ],
}

export const Users: CollectionConfig = {
  slug: 'users',
  labels: { singular: 'Usuario del panel', plural: 'Usuarios del panel' },
  auth: { tokenExpiration: 60 * 60 * 8, maxLoginAttempts: 5, lockTime: 15 * 60 * 1000 },
  admin: { useAsTitle: 'email', group: 'Sitio' },
  access: { read: isLoggedIn, create: isAdmin, update: ({ req, id }) => req.user?.id === id || isAdmin({ req }), delete: isAdmin },
  fields: [
    { name: 'name', type: 'text', required: true, label: 'Nombre' },
    {
      name: 'role',
      type: 'select',
      required: true,
      defaultValue: 'autor',
      saveToJWT: true,
      label: 'Rol',
      access: { update: adminField },
      options: [
        { label: 'Autor (escribe, no publica)', value: 'autor' },
        { label: 'Editor (publica y programa)', value: 'editor' },
        { label: 'SEO (metadatos, categorías y redirecciones)', value: 'seo' },
        { label: 'Administrador', value: 'admin' },
      ],
    },
    { name: 'author', type: 'relationship', relationTo: 'authors', label: 'Ficha pública de autor' },
  ],
}

import type { CollectionConfig } from 'payload'
import { anyone, editorsAndUp, isAdmin, seoAndUp } from '../access/roles'
import { slugField } from '../fields/slug'

export const Categories: CollectionConfig = {
  slug: 'categories',
  labels: { singular: 'Categoría', plural: 'Categorías' },
  admin: { useAsTitle: 'name', group: 'Blog' },
  access: { read: anyone, create: seoAndUp, update: seoAndUp, delete: isAdmin },
  fields: [
    { name: 'name', type: 'text', required: true, localized: true, label: 'Nombre' },
    { name: 'description', type: 'textarea', localized: true, maxLength: 160, label: 'Descripción', admin: { description: 'Se usa como meta descripción de la página de la categoría.' } },
    slugField('name', 'Se genera del nombre.'),
  ],
}

export const Cities: CollectionConfig = {
  slug: 'cities',
  labels: { singular: 'Ciudad', plural: 'Ciudades' },
  admin: { useAsTitle: 'name', group: 'Blog' },
  access: { read: anyone, create: isAdmin, update: seoAndUp, delete: isAdmin },
  fields: [
    { name: 'name', type: 'text', required: true, label: 'Nombre' },
    slugField('name', 'Igual al código de la ciudad en la vitrina: lima, cusco, arequipa o puno.'),
  ],
}

export const Tags: CollectionConfig = {
  slug: 'tags',
  labels: { singular: 'Etiqueta', plural: 'Etiquetas' },
  admin: { useAsTitle: 'name', group: 'Blog' },
  access: { read: anyone, create: seoAndUp, update: seoAndUp, delete: seoAndUp },
  fields: [{ name: 'name', type: 'text', required: true, localized: true, label: 'Nombre' }, slugField('name', 'Se genera del nombre.')],
}

export const Authors: CollectionConfig = {
  slug: 'authors',
  labels: { singular: 'Autor', plural: 'Autores' },
  admin: { useAsTitle: 'name', group: 'Blog' },
  access: { read: anyone, create: editorsAndUp, update: editorsAndUp, delete: isAdmin },
  fields: [
    { name: 'name', type: 'text', required: true, label: 'Nombre' },
    slugField('name', 'Se genera del nombre.'),
    { name: 'role', type: 'text', localized: true, label: 'Cargo o especialidad', admin: { description: 'Por ejemplo: Guía oficial en Cusco · redactora de rutas' } },
    { name: 'bio', type: 'textarea', localized: true, maxLength: 400, label: 'Biografía' },
    { name: 'avatar', type: 'upload', relationTo: 'media', label: 'Foto' },
    { name: 'verified', type: 'checkbox', defaultValue: false, label: 'Guía oficial verificado (carné MINCETUR)' },
    { name: 'sameAs', type: 'text', hasMany: true, label: 'Perfiles públicos', admin: { description: 'LinkedIn, Instagram u otros. Se publican en los datos estructurados del autor.' } },
  ],
}

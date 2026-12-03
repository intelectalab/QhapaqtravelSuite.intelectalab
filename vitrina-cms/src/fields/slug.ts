import type { Field, FieldHook } from 'payload'

export const slugify = (value: string): string =>
  value
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9\s-]/g, '')
    .trim()
    .replace(/\s+/g, '-')
    .replace(/-+/g, '-')
    .slice(0, 80)
    .replace(/-$/, '')

const formatSlug =
  (fallback: string): FieldHook =>
  ({ value, data, originalDoc }) => {
    if (typeof value === 'string' && value.trim()) return slugify(value)
    const source = (data?.[fallback] ?? originalDoc?.[fallback]) as string | undefined
    return source ? slugify(source) : value
  }

export const slugField = (fallback = 'title', description = 'Se genera del título. Debe contener la palabra clave. Cambiarlo en una entrada publicada crea una redirección 301.'): Field => ({
  name: 'slug',
  type: 'text',
  label: 'Slug (URL)',
  index: true,
  unique: true,
  required: true,
  admin: { position: 'sidebar', description },
  validate: (val: unknown) => (typeof val === 'string' && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(val) ? true : 'Usa solo minúsculas, números y guiones.'),
  hooks: { beforeValidate: [formatSlug(fallback)] },
})

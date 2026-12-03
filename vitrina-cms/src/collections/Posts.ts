import type { CollectionConfig } from 'payload'
import { BlocksFeature, FixedToolbarFeature, HeadingFeature, InlineToolbarFeature, lexicalEditor } from '@payloadcms/richtext-lexical'
import { POST_BLOCKS } from '../blocks'
import { editorsAndUp, hasRole, isLoggedIn, ownPostsOrEditors, publishedOrLoggedIn } from '../access/roles'
import { slugField } from '../fields/slug'
import { seoGuard } from '../hooks/seoGuard'
import { onlyEditorsPublish } from '../hooks/onlyEditorsPublish'
import { slugRedirect } from '../hooks/slugRedirect'
import { syncKipu, syncKipuDelete } from '../hooks/syncKipu'
import { postUrl } from '../lib/site'

export const Posts: CollectionConfig = {
  slug: 'posts',
  labels: { singular: 'Entrada', plural: 'Entradas' },
  admin: {
    useAsTitle: 'title',
    group: 'Blog',
    defaultColumns: ['title', 'city', 'author', '_status', 'seoScore', 'publishedAt', 'updatedAt'],
    listSearchableFields: ['title', 'slug', 'focusKeyword'],
    preview: (doc) => postUrl(String(doc?.slug ?? '')),
  },
  access: {
    read: publishedOrLoggedIn,
    create: isLoggedIn,
    update: ownPostsOrEditors,
    delete: editorsAndUp,
    readVersions: isLoggedIn,
  },
  versions: {
    drafts: { autosave: { interval: 800 }, schedulePublish: true, validate: false },
    maxPerDoc: 50,
  },
  fields: [
    {
      type: 'tabs',
      tabs: [
        {
          label: 'Contenido',
          fields: [
            { name: 'title', type: 'text', required: true, localized: true, maxLength: 110, label: 'Título (H1)' },
            { name: 'titleAccent', type: 'text', localized: true, label: 'Parte del título resaltada', admin: { description: 'Debe ser el final exacto del título; se pinta en cobalto.' } },
            { name: 'kicker', type: 'text', localized: true, label: 'Antetítulo', admin: { description: 'Por ejemplo: Guía de barrio · Lima 2026' } },
            { name: 'excerpt', type: 'textarea', required: true, localized: true, maxLength: 220, label: 'Entradilla' },
            {
              type: 'row',
              fields: [
                { name: 'heroImage', type: 'upload', relationTo: 'media', required: true, label: 'Portada', admin: { width: '50%' } },
                { name: 'heroCaption', type: 'text', localized: true, label: 'Pie de foto', admin: { width: '50%' } },
              ],
            },
            {
              name: 'content',
              type: 'richText',
              required: true,
              localized: true,
              label: 'Contenido',
              editor: lexicalEditor({
                features: ({ defaultFeatures }) => [
                  ...defaultFeatures.filter((feature) => feature.key !== 'heading'),
                  HeadingFeature({ enabledHeadingSizes: ['h2', 'h3', 'h4'] }),
                  BlocksFeature({ blocks: POST_BLOCKS }),
                  FixedToolbarFeature(),
                  InlineToolbarFeature(),
                ],
              }),
            },
            {
              name: 'faq',
              type: 'array',
              label: 'Preguntas frecuentes',
              admin: { description: 'Se publican al final del artículo y como datos estructurados para Google.' },
              fields: [
                { name: 'question', type: 'text', required: true, localized: true, label: 'Pregunta' },
                { name: 'answer', type: 'textarea', required: true, localized: true, label: 'Respuesta' },
              ],
            },
          ],
        },
        {
          label: 'Relaciones',
          fields: [
            { name: 'author', type: 'relationship', relationTo: 'authors', required: true, label: 'Autor' },
            { name: 'categories', type: 'relationship', relationTo: 'categories', hasMany: true, required: true, minRows: 1, label: 'Categorías' },
            { name: 'city', type: 'relationship', relationTo: 'cities', label: 'Ciudad', admin: { description: 'Si la entrada es de una ciudad, enlaza al menos 3 tours de la vitrina.' } },
            { name: 'tags', type: 'relationship', relationTo: 'tags', hasMany: true, label: 'Etiquetas' },
            { name: 'relatedPosts', type: 'relationship', relationTo: 'posts', hasMany: true, maxRows: 3, label: 'Artículos relacionados', filterOptions: ({ id }) => ({ id: { not_equals: id } }) },
          ],
        },
      ],
    },
    slugField('title'),
    { name: 'focusKeyword', type: 'text', required: true, label: 'Palabra clave principal', admin: { position: 'sidebar' } },
    { name: 'publishedAt', type: 'date', label: 'Fecha de publicación', admin: { position: 'sidebar', date: { pickerAppearance: 'dayAndTime' } } },
    { name: 'noindex', type: 'checkbox', defaultValue: false, label: 'No indexar en buscadores', admin: { position: 'sidebar' }, access: { update: ({ req }) => hasRole(req, 'editor', 'seo') } },
    { name: 'canonicalUrl', type: 'text', label: 'URL canónica (opcional)', admin: { position: 'sidebar', description: 'Vacía usa la dirección de la entrada.' } },
    { name: 'wordCount', type: 'number', label: 'Palabras', admin: { position: 'sidebar', readOnly: true } },
    { name: 'readingMinutes', type: 'number', label: 'Minutos de lectura', admin: { position: 'sidebar', readOnly: true } },
    { name: 'seoScore', type: 'number', label: 'Puntaje SEO', admin: { position: 'sidebar', readOnly: true } },
    { name: 'seoChecks', type: 'json', label: 'Revisión SEO', admin: { position: 'sidebar', readOnly: true, description: 'Resultado de las reglas en el último guardado.' } },
    {
      name: 'createdBy',
      type: 'relationship',
      relationTo: 'users',
      label: 'Creada por',
      admin: { position: 'sidebar', readOnly: true },
      hooks: { beforeChange: [({ req, operation, value }) => (operation === 'create' ? (req.user?.id ?? value) : value)] },
    },
    { name: 'kipuSyncedAt', type: 'date', label: 'Sincronizada con KipuControl', admin: { position: 'sidebar', readOnly: true } },
  ],
  hooks: {
    beforeChange: [onlyEditorsPublish, seoGuard],
    afterChange: [slugRedirect, syncKipu],
    afterDelete: [syncKipuDelete],
  },
}

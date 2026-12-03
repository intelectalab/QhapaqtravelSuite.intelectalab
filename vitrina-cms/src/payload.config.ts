import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { buildConfig } from 'payload'
import { es } from '@payloadcms/translations/languages/es'
import { en } from '@payloadcms/translations/languages/en'
import { postgresAdapter } from '@payloadcms/db-postgres'
import { lexicalEditor } from '@payloadcms/richtext-lexical'
import { seoPlugin } from '@payloadcms/plugin-seo'
import { redirectsPlugin } from '@payloadcms/plugin-redirects'
import { nestedDocsPlugin } from '@payloadcms/plugin-nested-docs'
import { s3Storage } from '@payloadcms/storage-s3'
import sharp from 'sharp'
import { Posts } from './collections/Posts'
import { Authors, Categories, Cities, Tags } from './collections/taxonomy'
import { Media, Users } from './collections/system'
import { seoAndUp } from './access/roles'
import { SEO_LIMITS } from './lib/seo-rules'
import { CMS_URL, postUrl, SITE_NAME, SITE_URL } from './lib/site'

const dirname = path.dirname(fileURLToPath(import.meta.url))

type SeoDoc = { title?: string; excerpt?: string; slug?: string; heroImage?: unknown }

const trimTitle = (title: string): string => (title.length > SEO_LIMITS.metaTitle.max ? title.slice(0, SEO_LIMITS.metaTitle.max - 1).trimEnd() + '…' : title)

export default buildConfig({
  serverURL: CMS_URL,
  secret: process.env.PAYLOAD_SECRET as string,
  admin: {
    user: Users.slug,
    meta: { titleSuffix: ` · Blog de ${SITE_NAME}` },
    importMap: { baseDir: path.resolve(dirname) },
    dateFormat: 'dd/MM/yyyy HH:mm',
  },
  collections: [Posts, Categories, Cities, Tags, Authors, Media, Users],
  editor: lexicalEditor({}),
  localization: {
    locales: [
      { label: 'Español', code: 'es' },
      { label: 'English', code: 'en' },
      { label: 'Português', code: 'pt' },
    ],
    defaultLocale: 'es',
    fallback: true,
  },
  i18n: { supportedLanguages: { es, en }, fallbackLanguage: 'es' },
  db: postgresAdapter({
    pool: { connectionString: process.env.DATABASE_URI },
    schemaName: 'payload',
    migrationDir: path.resolve(dirname, 'migrations'),
    push: false,
  }),
  sharp,
  typescript: { outputFile: path.resolve(dirname, 'payload-types.ts') },
  cors: [CMS_URL, new URL(SITE_URL).origin],
  csrf: [CMS_URL],
  graphQL: { disable: true },
  plugins: [
    seoPlugin({
      collections: ['posts'],
      uploadsCollection: 'media',
      tabbedUI: true,
      generateTitle: ({ doc }) => trimTitle((doc as SeoDoc)?.title ?? ''),
      generateDescription: ({ doc }) => ((doc as SeoDoc)?.excerpt ?? '').slice(0, SEO_LIMITS.metaDescription.max),
      generateURL: ({ doc }) => postUrl((doc as SeoDoc)?.slug ?? ''),
      generateImage: ({ doc }) => {
        const hero = (doc as SeoDoc)?.heroImage
        return (hero && typeof hero === 'object' ? (hero as { id: string }).id : (hero as string)) ?? ''
      },
      fields: ({ defaultFields }) => [...defaultFields, { name: 'ogTitle', type: 'text', label: 'Título para redes (opcional)', localized: true, maxLength: 90 }],
    }),
    redirectsPlugin({
      collections: ['posts'],
      redirectTypes: ['301', '302'],
      overrides: {
        admin: { group: 'Sitio' },
        labels: { singular: 'Redirección', plural: 'Redirecciones' },
        access: { read: () => true, create: seoAndUp, update: seoAndUp, delete: seoAndUp },
      },
    }),
    nestedDocsPlugin({
      collections: ['categories'],
      generateLabel: (_, doc) => String((doc as { name?: string }).name ?? ''),
      generateURL: (docs) => docs.reduce((url, doc) => `${url}/${String((doc as { slug?: string }).slug ?? '')}`, ''),
    }),
    s3Storage({
      collections: { media: { prefix: 'blog' } },
      bucket: process.env.S3_BUCKET as string,
      config: {
        region: process.env.S3_REGION,
        endpoint: process.env.S3_ENDPOINT || undefined,
        credentials: { accessKeyId: process.env.S3_ACCESS_KEY_ID as string, secretAccessKey: process.env.S3_SECRET_ACCESS_KEY as string },
        forcePathStyle: Boolean(process.env.S3_ENDPOINT),
      },
    }),
  ],
})

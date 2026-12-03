const trim = (value: string | undefined, fallback: string): string => (value || fallback).replace(/\/$/, '')

export const CMS_URL = trim(process.env.CMS_PUBLIC_URL, 'http://localhost:3300')
export const SITE_URL = trim(process.env.SITE_PUBLIC_URL, 'https://rutaslibres.pe')
export const KIPU_API_URL = trim(process.env.KIPU_API_URL, 'http://nginx')
export const SITE_NAME = 'Rutas Libres Perú'

export const postUrl = (slug: string): string => `${SITE_URL}/blog/${slug}`

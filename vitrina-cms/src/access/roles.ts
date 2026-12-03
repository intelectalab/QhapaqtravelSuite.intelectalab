import type { Access, FieldAccess, PayloadRequest, Where } from 'payload'

export type CmsRole = 'autor' | 'editor' | 'seo' | 'admin'

const roleOf = (req: PayloadRequest): CmsRole | null => (req.user as { role?: CmsRole } | null)?.role ?? null

export const hasRole = (req: PayloadRequest, ...roles: CmsRole[]): boolean => {
  const role = roleOf(req)
  return role !== null && (role === 'admin' || roles.includes(role))
}

export const isAdmin: Access = ({ req }) => hasRole(req)
export const isLoggedIn: Access = ({ req }) => Boolean(req.user)
export const editorsAndUp: Access = ({ req }) => hasRole(req, 'editor')
export const seoAndUp: Access = ({ req }) => hasRole(req, 'editor', 'seo')
export const anyone: Access = () => true

export const publishedOrLoggedIn: Access = ({ req }) => {
  if (req.user) return true
  const onlyPublished: Where = { _status: { equals: 'published' } }
  return onlyPublished
}

export const ownPostsOrEditors: Access = ({ req }) => {
  if (hasRole(req, 'editor', 'seo')) return true
  if (roleOf(req) === 'autor') {
    const mine: Where = { createdBy: { equals: req.user?.id } }
    return mine
  }
  return false
}

export const adminField: FieldAccess = ({ req }) => hasRole(req)

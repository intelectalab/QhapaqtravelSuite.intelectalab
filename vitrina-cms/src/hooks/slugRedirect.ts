import type { CollectionAfterChangeHook } from 'payload'

export const slugRedirect: CollectionAfterChangeHook = async ({ doc, previousDoc, operation, req }) => {
  if (operation !== 'update' || !previousDoc?.slug || previousDoc.slug === doc.slug || previousDoc._status !== 'published') return doc

  const from = `/blog/${previousDoc.slug}`
  const data = { from, to: { type: 'reference' as const, reference: { relationTo: 'posts' as const, value: doc.id } }, type: '301' as const }
  const existing = await req.payload.find({ collection: 'redirects', where: { from: { equals: from } }, limit: 1, depth: 0, req })
  if (existing.docs[0]) await req.payload.update({ collection: 'redirects', id: existing.docs[0].id, data, req })
  else await req.payload.create({ collection: 'redirects', data, req })

  const chained = await req.payload.find({ collection: 'redirects', where: { from: { equals: `/blog/${doc.slug}` } }, limit: 10, depth: 0, req })
  for (const loop of chained.docs) await req.payload.delete({ collection: 'redirects', id: loop.id, req })

  return doc
}

type Node = Record<string, unknown>

const base = { format: '', indent: 0, version: 1, direction: 'ltr' as const }

export const text = (value: string): Node => ({ type: 'text', text: value, format: 0, style: '', mode: 'normal', detail: 0, version: 1 })

export const paragraph = (value: string): Node => ({ ...base, type: 'paragraph', textFormat: 0, textStyle: '', children: [text(value)] })

export const heading = (value: string, tag: 'h2' | 'h3' | 'h4' = 'h2'): Node => ({ ...base, type: 'heading', tag, children: [text(value)] })

export const bulletList = (items: string[]): Node => ({
  ...base,
  type: 'list',
  listType: 'bullet',
  tag: 'ul',
  start: 1,
  children: items.map((item, index) => ({ ...base, type: 'listitem', value: index + 1, children: [text(item)] })),
})

export const block = (fields: Record<string, unknown>): Node => ({ type: 'block', format: '', version: 2, fields: { blockName: '', ...fields } })

export const root = (children: Node[]) => ({ root: { ...base, type: 'root', children } })

export function fromPlainText(body: string): Node[] {
  const nodes: Node[] = []
  let list: string[] = []
  const flush = () => {
    if (list.length) nodes.push(bulletList(list))
    list = []
  }
  for (const raw of body.split('\n')) {
    const line = raw.trim()
    if (line === '') continue
    if (line.startsWith('- ')) {
      list.push(line.slice(2))
      continue
    }
    flush()
    nodes.push(line.startsWith('#') ? heading(line.replace(/^#+\s*/, '')) : paragraph(line))
  }
  flush()
  return nodes
}

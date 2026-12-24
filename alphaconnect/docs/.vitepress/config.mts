import { readdirSync, readFileSync } from 'node:fs'
import { basename, extname, join, relative, sep } from 'node:path'
import { fileURLToPath } from 'node:url'
import { withMermaid } from 'vitepress-plugin-mermaid'
import { defineConfig } from 'vitepress'

const docsRoot = fileURLToPath(new URL('../', import.meta.url))

function pageTitle(filePath: string): string {
  const contents = readFileSync(filePath, 'utf8')
  const heading = contents.match(/^#\s+(.+)$/m)?.[1]
  return heading?.replace(/[`*_]/g, '').trim() ?? basename(filePath, extname(filePath))
}

function sectionTitle(directoryName: string): string {
  return directoryName
    .replace(/^\d+[-_. ]*/, '')
    .replace(/[-_]/g, ' ')
    .replace(/\b\w/g, (letter) => letter.toUpperCase())
}

function sidebarItems(directory: string): object[] {
  const absoluteDirectory = join(docsRoot, directory)
  const entries = readdirSync(absoluteDirectory, { withFileTypes: true })
    .filter((entry) => !entry.name.startsWith('.'))
    .sort((left, right) => left.name.localeCompare(right.name, undefined, { numeric: true }))

  return entries.flatMap((entry) => {
    const absolutePath = join(absoluteDirectory, entry.name)

    if (entry.isDirectory()) {
      const items = sidebarItems(relative(docsRoot, absolutePath))
      return items.length ? [{ text: sectionTitle(entry.name), collapsed: false, items }] : []
    }

    if (extname(entry.name).toLowerCase() !== '.md') {
      return []
    }

    const pagePath = relative(docsRoot, absolutePath)
      .split(sep)
      .join('/')
      .replace(/\.md$/i, '')
    const link = pagePath.endsWith('/index') ? `/${pagePath.slice(0, -'/index'.length)}/` : `/${pagePath}`

    return [{ text: pageTitle(absolutePath), link }]
  })
}

export default withMermaid(defineConfig({
  lang: 'en-US',
  title: 'ALPHACONNECT Knowledge Base',
  description: 'Product guides and technical references for ALPHACONNECT.',
  cleanUrls: true,
  ignoreDeadLinks: [
    (url) => /\/(?:app|routes|database|resources|tests|config|bootstrap|public|storage|scripts|services|deploy)\//.test(url),
  ],
  markdown: {
    lineNumbers: true,
    languageAlias: {
      env: 'dotenv',
      routeros: 'bash',
    },
    container: {
      customContainers: {
        security: 'SECURITY',
        deprecated: 'DEPRECATED',
      },
    },
  },
  themeConfig: {
    nav: [
      { text: 'Product Guides', link: '/product/' },
      { text: 'Technical Reference', link: '/technical/README' },
      { text: 'Reference Gaps', link: '/REFERENCE_GAPS' },
    ],
    sidebar: [
      {
        text: 'Product Guides',
        items: sidebarItems('product'),
      },
      {
        text: 'Technical Knowledge Base',
        items: sidebarItems('technical'),
      },
      {
        text: 'Documentation Governance',
        items: [
          { text: 'Documentation Home', link: '/README' },
          { text: 'Reference Gaps', link: '/REFERENCE_GAPS' },
        ],
      },
    ],
    search: {
      provider: 'local',
    },
    outline: {
      level: [2, 3],
      label: 'On this page',
    },
    docFooter: {
      prev: 'Previous page',
      next: 'Next page',
    },
    darkModeSwitchLabel: 'Appearance',
  },
}))
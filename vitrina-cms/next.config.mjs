import { withPayload } from '@payloadcms/next/withPayload'

const nextConfig = {
  distDir: process.env.NEXT_DIST_DIR || '.next',
  async headers() {
    return [{ source: '/:path*', headers: [{ key: 'X-Robots-Tag', value: 'noindex, nofollow' }, { key: 'X-Frame-Options', value: 'SAMEORIGIN' }] }]
  },
}

export default withPayload(nextConfig, { devBundleServerPackages: false })

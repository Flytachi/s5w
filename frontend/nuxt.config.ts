import { readFileSync } from 'node:fs'

// The release the panel was built from, shown in the sidebar. The panel and the service
// ship as one image, so the panel's own version is the service's — kept in package.json
// and raised with every release, as the CHANGELOG is.
const { version } = JSON.parse(readFileSync(new URL('./package.json', import.meta.url), 'utf8')) as { version: string }

// SPA: the HTML is a shell and the app renders in the browser. The application serves
// the build on its own port (Nuxt::spa in bootstrap.php), and /admin on that port goes
// to the controllers — one origin, so the admin session cookie just works.
export default defineNuxtConfig({
  compatibilityDate: '2026-10-01',
  ssr: false,
  devtools: { enabled: false },
  telemetry: false,

  runtimeConfig: { public: { version } },

  css: [
    '~/assets/css/fonts.css',
    '~/assets/css/base.css',
    '~/assets/css/shell.css',
    '~/assets/css/components.css',
    '~/assets/css/pages.css',
    '~/assets/css/app.css',
  ],

  app: {
    head: {
      title: 's5w',
      meta: [
        { charset: 'utf-8' },
        { name: 'viewport', content: 'width=device-width, initial-scale=1, viewport-fit=cover' },
        { name: 'robots', content: 'noindex, nofollow' },
        { name: 'theme-color', content: '#3b5bdb' },
      ],
      link: [
        { rel: 'icon', href: '/favicon.svg', type: 'image/svg+xml' },
        { rel: 'icon', href: '/favicon-32.png', sizes: '32x32', type: 'image/png' },
        { rel: 'apple-touch-icon', href: '/apple-touch-icon.png' },
      ],
      script: [
        {
          // Theme and language before the first paint: the shell must not flash light
          // in the dark theme or English in Russian.
          tagPosition: 'head',
          innerHTML: `(function(){try{var t=localStorage.getItem('theme');var d=t?t==='dark':matchMedia('(prefers-color-scheme: dark)').matches;if(d)document.documentElement.dataset.theme='dark';var l=(document.cookie.match(/(?:^|; )lang=(en|ru)/)||[])[1];document.documentElement.lang=l==='ru'?'ru':'en'}catch(e){}})()`,
        },
      ],
    },
  },

  // `call run dev` runs `nuxt dev` behind the application's own address: no proxy here.
  nitro: { compressPublicAssets: true },
})

// Preset de Tailwind de KipuControl — sistema «Andean Operations Modernity» (diseño de Stitch, v2.12).
// Generado desde el tailwind.config de las pantallas de Stitch de la landing + alias de marca (navy, royal, sun, soft-blue, ok).
// Uso: apps/landing/tailwind.config.ts → presets: [kipucontrolPreset]
import type { Config } from 'tailwindcss'

const kipucontrolPreset = {
  darkMode: 'class',
  content: [],
  theme: { extend: {
      "colors": {
        "background": "#f8f9ff",
        "surface-container-high": "#dde9ff",
        "on-secondary-fixed-variant": "#6e3512",
        "primary-fixed": "#d7e3ff",
        "primary-container": "#023577",
        "surface-container": "#e6eeff",
        "on-error-container": "#93000a",
        "outline-variant": "#c3c6d2",
        "primary-fixed-dim": "#acc6ff",
        "on-background": "#101c2c",
        "error-container": "#ffdad6",
        "surface-tint": "#1b6fc4",
        "on-primary-fixed-variant": "#1a4487",
        "on-tertiary-fixed": "#00201d",
        "error": "#ba1a1a",
        "surface-container-highest": "#d7e3fa",
        "inverse-surface": "#253142",
        "surface": "#f8f9ff",
        "secondary-container": "#fe7502",
        "surface-container-low": "#eff4ff",
        "on-tertiary-fixed-variant": "#00504b",
        "tertiary": "#003a36",
        "tertiary-fixed": "#a5efe7",
        "on-primary": "#ffffff",
        "on-surface": "#101c2c",
        "inverse-on-surface": "#eaf1ff",
        "surface-dim": "#cedbf1",
        "on-tertiary-container": "#ffffff",
        "primary": "#002254",
        "surface-container-lowest": "#ffffff",
        "surface-variant": "#d7e3fa",
        "secondary-fixed-dim": "#ffb58d",
        "tertiary-fixed-dim": "#7fd3ca",
        "on-secondary": "#ffffff",
        "outline": "#737782",
        "on-primary-fixed": "#001a42",
        "inverse-primary": "#acc6ff",
        "secondary-fixed": "#ffdac7",
        "tertiary-container": "#0c6f68",
        "on-secondary-container": "#1b1a14",
        "on-secondary-fixed": "#2e1303",
        "on-primary-container": "#80a5ed",
        "on-tertiary": "#ffffff",
        "surface-bright": "#f8f9ff",
        "secondary": "#91481b",
        "on-surface-variant": "#434751",
        "on-error": "#ffffff",
        "navy": "#023577",
        "royal": "#1B6FC4",
        "sun": "#FE7502",
        "on-sun": "#1B1A14",
        "action": "#0C6F68",
        "on-action": "#FFFFFF",
        "soft-blue": "#E8EEF6",
        "ok": "#12875C",
        "canvas": "#FAFAFB",
        "line": "#ECEEF2",
        "ink": "#16182A",
        "slate": "#4A4E63"
      },
      "borderRadius": {
        "DEFAULT": "0.25rem",
        "lg": "0.5rem",
        "xl": "0.75rem",
        "full": "9999px"
      },
      "spacing": {
        "margin": "2rem",
        "space-md": "1rem",
        "space-xl": "2.5rem",
        "space-lg": "1.5rem",
        "space-sm": "0.5rem",
        "margin-mobile": "1rem",
        "space-xs": "0.25rem",
        "gutter-mobile": "1rem",
        "gutter": "1.5rem"
      },
      "fontFamily": {
        "display-hero": [
          "Plus Jakarta Sans"
        ],
        "body-sm": [
          "Plus Jakarta Sans"
        ],
        "label-caps": [
          "Plus Jakarta Sans"
        ],
        "body-md": [
          "Plus Jakarta Sans"
        ],
        "body-lg": [
          "Plus Jakarta Sans"
        ],
        "display-hero-mobile": [
          "Plus Jakarta Sans"
        ],
        "metric-display": [
          "Plus Jakarta Sans"
        ],
        "headline-lg-mobile": [
          "Plus Jakarta Sans"
        ],
        "headline-sm": [
          "Plus Jakarta Sans"
        ],
        "title-lg": [
          "Plus Jakarta Sans"
        ],
        "headline-md": [
          "Plus Jakarta Sans"
        ],
        "headline-lg": [
          "Plus Jakarta Sans"
        ],
        "sans": [
          "\"Plus Jakarta Sans\"",
          "system-ui",
          "sans-serif"
        ]
      },
      "fontSize": {
        "display-hero": [
          "60px",
          {
            "lineHeight": "68px",
            "letterSpacing": "-0.03em",
            "fontWeight": "800"
          }
        ],
        "body-sm": [
          "13px",
          {
            "lineHeight": "18px",
            "fontWeight": "500"
          }
        ],
        "label-caps": [
          "11px",
          {
            "lineHeight": "14px",
            "letterSpacing": "0.06em",
            "fontWeight": "700"
          }
        ],
        "body-md": [
          "15px",
          {
            "lineHeight": "24px",
            "fontWeight": "400"
          }
        ],
        "body-lg": [
          "17px",
          {
            "lineHeight": "27px",
            "fontWeight": "400"
          }
        ],
        "display-hero-mobile": [
          "40px",
          {
            "lineHeight": "48px",
            "letterSpacing": "-0.025em",
            "fontWeight": "800"
          }
        ],
        "metric-display": [
          "34px",
          {
            "lineHeight": "40px",
            "letterSpacing": "-0.02em",
            "fontWeight": "800"
          }
        ],
        "headline-lg-mobile": [
          "30px",
          {
            "lineHeight": "38px",
            "letterSpacing": "-0.02em",
            "fontWeight": "700"
          }
        ],
        "headline-sm": [
          "22px",
          {
            "lineHeight": "30px",
            "letterSpacing": "-0.01em",
            "fontWeight": "600"
          }
        ],
        "title-lg": [
          "19px",
          {
            "lineHeight": "26px",
            "letterSpacing": "-0.005em",
            "fontWeight": "600"
          }
        ],
        "headline-md": [
          "28px",
          {
            "lineHeight": "36px",
            "letterSpacing": "-0.015em",
            "fontWeight": "700"
          }
        ],
        "headline-lg": [
          "40px",
          {
            "lineHeight": "48px",
            "letterSpacing": "-0.02em",
            "fontWeight": "700"
          }
        ]
      }
    } },
} satisfies Config

export default kipucontrolPreset

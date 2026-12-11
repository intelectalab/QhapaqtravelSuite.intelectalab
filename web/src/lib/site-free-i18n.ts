import type { SiteLocale } from "./site-i18n";

const FREE_TEXT = {
  es: {
    services: "Servicios",
    servicesTitle: "Lo que hacemos",
    products: (count: number) => (count === 1 ? "1 opción publicada" : `${count} opciones publicadas`),
    seeAll: "Ver todo",
    collection: "Colección",
    today: "Hoy",
    todayTitle: "Salidas de hoy",
    press: "Prensa",
    pressTitle: "Hablan de nosotros",
    readArticle: "Leer la nota",
    clients: "Clientes",
    clientsTitle: "Confían en nosotros",
    cases: "Casos",
    casesTitle: "Viajes que organizamos",
    route: "Recorrido",
    stops: (count: number) => (count === 1 ? "1 parada" : `${count} paradas`),
    start: "Inicio",
    end: "Llegada",
    startDirections: "Cómo llegar al inicio",
    sketch: "Mapa esquemático, no a escala.",
    seeTrip: "Ver el viaje",
  },
  en: {
    services: "Services",
    servicesTitle: "What we do",
    products: (count: number) => (count === 1 ? "1 option available" : `${count} options available`),
    seeAll: "See all",
    collection: "Collection",
    today: "Today",
    todayTitle: "Today's departures",
    press: "Press",
    pressTitle: "In the press",
    readArticle: "Read the article",
    clients: "Clients",
    clientsTitle: "They trust us",
    cases: "Case studies",
    casesTitle: "Trips we organized",
    route: "Route",
    stops: (count: number) => (count === 1 ? "1 stop" : `${count} stops`),
    start: "Start",
    end: "Finish",
    startDirections: "Directions to the start",
    sketch: "Schematic map, not to scale.",
    seeTrip: "See the trip",
  },
} satisfies Record<SiteLocale, Record<string, unknown>>;

export function freeText(locale: SiteLocale) {
  return FREE_TEXT[locale];
}

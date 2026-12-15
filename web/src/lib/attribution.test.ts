import { describe, expect, it } from "vitest";
import { combine, mergeTouch, parseAttribution, touchFrom, widgetTouch } from "./attribution";

const now = new Date("2026-12-12T15:00:00Z");

describe("origen del visitante del sitio", () => {
  it("toma los parámetros del anuncio y la página de llegada", () => {
    expect(touchFrom("https://andes.kipucontrol.pe/tours/cusco?utm_source=facebook&utm_medium=paid&utm_campaign=cusco-verano&utm_content=video&otro=1", "https://l.facebook.com/", now)).toEqual({
      at: "2026-12-12T15:00:00.000Z",
      landing: "/tours/cusco",
      utm_source: "facebook",
      utm_medium: "paid",
      utm_campaign: "cusco-verano",
      utm_content: "video",
      referrer: "https://l.facebook.com/",
    });
  });

  it("reconoce el clic de un anuncio y la red de origen, pero no la navegación interna ni la visita directa", () => {
    expect(touchFrom("https://andes.kipucontrol.pe/?gclid=Cj0K", "", now)).toMatchObject({ gclid: "Cj0K" });
    expect(touchFrom("https://andes.kipucontrol.pe/", "https://www.google.com/", now)).toMatchObject({ referrer: "https://www.google.com/" });
    expect(touchFrom("https://andes.kipucontrol.pe/contacto", "https://andes.kipucontrol.pe/", now)).toBeNull();
    expect(touchFrom("https://andes.kipucontrol.pe/", "", now)).toBeNull();
  });

  it("conserva el primer contacto y reemplaza el último", () => {
    const first = touchFrom("https://andes.kipucontrol.pe/?utm_source=facebook&utm_campaign=a", "", new Date("2026-11-01T10:00:00Z"));
    const second = touchFrom("https://andes.kipucontrol.pe/?utm_source=google&utm_campaign=b", "", now);
    const pair = mergeTouch(mergeTouch(null, first), second);
    expect(pair?.first.utm_campaign).toBe("a");
    expect(pair?.last.utm_campaign).toBe("b");
    expect(mergeTouch(pair, null)).toBe(pair);
  });

  it("une lo guardado con la sesión y descarta lo vencido o dañado", () => {
    const kept = { first: { utm_campaign: "a", at: "2026-11-01T10:00:00Z" }, last: { utm_campaign: "a", at: "2026-11-01T10:00:00Z" } };
    const session = { first: { utm_campaign: "b", at: "2026-12-12T14:00:00Z" }, last: { utm_campaign: "b", at: "2026-12-12T14:00:00Z" } };
    expect(combine(kept, session)).toEqual({ first: kept.first, last: session.last });
    expect(combine(null, session)).toBe(session);
    expect(parseAttribution(JSON.stringify(kept), now)?.first.utm_campaign).toBe("a");
    expect(parseAttribution(JSON.stringify(kept), new Date("2027-03-01T00:00:00Z"))).toBeNull();
    expect(parseAttribution("{roto", now)).toBeNull();
  });

  it("en el widget toma el origen de la página que lo inserta", () => {
    expect(widgetTouch("https://andes.kipucontrol.pe/widget/catalogo?key=pk&utm_source=blog&utm_campaign=widget-blog&kc_ref=https%3A%2F%2Fwww.google.com%2F&kc_page=%2Ftours", now)).toMatchObject({ utm_source: "blog", utm_campaign: "widget-blog", referrer: "https://www.google.com/", landing: "/tours" });
  });
});

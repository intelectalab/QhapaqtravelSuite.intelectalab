"""Exporta las incidencias abiertas del repositorio a archivos markdown."""
import json
import pathlib
import re
import subprocess
import unicodedata

REPO = "intelectalab/QhapaqtravelSuite.intelectalab"
OUT = pathlib.Path(__file__).resolve().parent

ORDEN = ["bloqueante", "prioridad-alta", "prioridad-media", "prioridad-baja"]


def slug(texto: str) -> str:
    t = unicodedata.normalize("NFD", texto.lower())
    t = "".join(c for c in t if unicodedata.category(c) != "Mn")
    t = re.sub(r"\[epica\]\s*", "", t)
    t = re.sub(r"[^a-z0-9]+", "-", t).strip("-")
    return t[:48].rstrip("-")


raw = subprocess.run(
    ["gh", "api", f"repos/{REPO}/issues?state=open&per_page=100", "--paginate"],
    capture_output=True, text=True, check=True).stdout
issues = [i for i in json.loads(raw) if "pull_request" not in i]
issues.sort(key=lambda i: i["number"])

OUT.mkdir(parents=True, exist_ok=True)
for f in OUT.glob("*.md"):
    f.unlink()

filas = []
for it in issues:
    etiquetas = [l["name"] for l in it["labels"]]
    prio = next((e for e in ORDEN if e in etiquetas), "sin-prioridad")
    nombre = f"{it['number']:02d}-{slug(it['title'])}.md"
    cuerpo = (
        f"# #{it['number']} · {it['title']}\n\n"
        f"- **Prioridad:** {prio}\n"
        f"- **Etiquetas:** {', '.join(etiquetas) or '—'}\n"
        f"- **En GitHub:** {it['html_url']}\n\n---\n\n"
        f"{it['body'].strip()}\n"
    )
    (OUT / nombre).write_text(cuerpo, encoding="utf-8")
    filas.append((it["number"], it["title"], prio, nombre))

orden_prio = {e: n for n, e in enumerate(ORDEN)}
filas_ord = sorted(filas, key=lambda f: (orden_prio.get(f[2], 9), f[0]))

idx = [
    "# Incidencias abiertas",
    "",
    "Copia en el repositorio de las incidencias de GitHub, para que estén disponibles",
    "sin salir del código. **GitHub es la fuente de verdad**: si una incidencia se",
    "cierra o se edita allá, esta copia queda vieja hasta que alguien vuelva a exportarla.",
    "",
    "El orden de trabajo y las dependencias están en `docs/ENTREGA-DESARROLLO.md`.",
    "",
    "| # | Incidencia | Prioridad | Archivo |",
    "| --- | --- | --- | --- |",
]
for n, t, p, f in filas_ord:
    idx.append(f"| {n} | {t} | {p} | [{f}](./{f}) |")
idx.append("")
(OUT / "README.md").write_text("\n".join(idx), encoding="utf-8")

print(f"exportadas {len(filas)} incidencias")
for e in ORDEN:
    print(" ", e, sum(1 for f in filas if f[2] == e))

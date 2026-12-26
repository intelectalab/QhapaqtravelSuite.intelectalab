const NAMES: Record<string, string> = {
  Lead: "Consulta",
  "Rooming list": "Lista de habitaciones",
  Hold: "Cupos separados",
  "Contenido CMS": "Contenido del sitio",
};

export const auditEntityName = (entity: string): string => NAMES[entity] ?? entity;

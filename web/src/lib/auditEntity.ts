const NAMES: Record<string, string> = {
  Lead: "Consulta",
  "Rooming list": "Lista de habitaciones",
  Marketplace: "Mercado entre agencias",
  "Alianza marketplace": "Alianza del mercado entre agencias",
  "Venta marketplace": "Venta del mercado entre agencias",
  "Liquidación marketplace": "Liquidación del mercado entre agencias",
  "Producto en e-commerce": "Producto en la tienda en línea",
  Job: "Proceso automático",
  Hold: "Cupos separados",
  "Contenido CMS": "Contenido del sitio",
};

export const auditEntityName = (entity: string): string => NAMES[entity] ?? entity;

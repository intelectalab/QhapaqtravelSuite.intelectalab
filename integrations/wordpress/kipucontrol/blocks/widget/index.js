(function (blocks, element, blockEditor, components, i18n) {
  var el = element.createElement;
  var __ = i18n.__;
  var data = window.kipucontrolBlock || { connected: false, product: "KipuControl", products: [], categories: [], defaults: {}, settingsUrl: "" };

  var METHODS = [
    { value: "", label: __("El configurado en tu cuenta", "kipucontrol") },
    { value: "webcomponent", label: __("Integrado en la página", "kipucontrol") },
    { value: "iframe", label: __("Ventana aislada (iframe)", "kipucontrol") },
    { value: "script", label: __("Botón que abre el widget", "kipucontrol") },
    { value: "link", label: __("Enlace directo", "kipucontrol") },
  ];

  function nameOf(code) {
    for (var index = 0; index < data.products.length; index++) {
      if (data.products[index].code === code) return data.products[index].name;
    }
    return code;
  }

  function summary(attributes) {
    var mode = attributes.mode || (attributes.product ? "producto" : attributes.category ? "catalogo" : data.defaults.mode || "producto");
    if (mode === "catalogo") {
      var category = attributes.category || data.defaults.category;
      return category ? __("Catálogo · ", "kipucontrol") + category : __("Catálogo completo", "kipucontrol");
    }
    var product = attributes.product || data.defaults.product;
    return product ? nameOf(product) : __("Producto predeterminado de tu cuenta", "kipucontrol");
  }

  blocks.registerBlockType("kipucontrol/widget", {
    edit: function (props) {
      var attributes = props.attributes;
      var set = props.setAttributes;
      var mode = attributes.mode || (data.defaults.mode === "catalogo" ? "catalogo" : "producto");
      var method = attributes.method || data.defaults.method || "webcomponent";
      var controls = [
        el(components.SelectControl, {
          key: "mode",
          label: __("Qué muestra", "kipucontrol"),
          value: attributes.mode,
          options: [
            { value: "", label: __("Lo configurado en tu cuenta", "kipucontrol") },
            { value: "producto", label: __("Un producto", "kipucontrol") },
            { value: "catalogo", label: __("Catálogo por categoría", "kipucontrol") },
          ],
          onChange: function (value) {
            set({ mode: value, product: value === "producto" ? attributes.product : "", category: value === "catalogo" ? attributes.category : "" });
          },
        }),
        mode === "catalogo"
          ? el(components.SelectControl, {
              key: "category",
              label: __("Categoría", "kipucontrol"),
              value: attributes.category,
              options: [{ value: "", label: __("Todas las categorías", "kipucontrol") }].concat(
                data.categories.map(function (category) {
                  return { value: category, label: category };
                })
              ),
              onChange: function (value) {
                set({ category: value });
              },
            })
          : el(components.SelectControl, {
              key: "product",
              label: __("Producto", "kipucontrol"),
              value: attributes.product,
              options: [{ value: "", label: __("El predeterminado de tu cuenta", "kipucontrol") }].concat(
                data.products.map(function (product) {
                  return { value: product.code, label: product.name };
                })
              ),
              onChange: function (value) {
                set({ product: value });
              },
            }),
        el(components.SelectControl, {
          key: "method",
          label: __("Forma de mostrarlo", "kipucontrol"),
          value: attributes.method,
          options: METHODS,
          onChange: function (value) {
            set({ method: value });
          },
        }),
      ];

      if (method === "script" || method === "link") {
        controls.push(
          el(components.TextControl, {
            key: "button",
            label: __("Texto del botón", "kipucontrol"),
            value: attributes.buttonText,
            placeholder: __("Reservar", "kipucontrol"),
            onChange: function (value) {
              set({ buttonText: value });
            },
          })
        );
      }

      var placeholder = el(
        components.Placeholder,
        {
          icon: "calendar-alt",
          label: __("Widget de reservas", "kipucontrol") + " · " + data.product,
          instructions: data.connected ? summary(attributes) : __("Conecta el plugin con la clave de tu cuenta para mostrar el widget.", "kipucontrol"),
        },
        data.connected
          ? null
          : el(components.Button, { variant: "secondary", href: data.settingsUrl }, __("Abrir los ajustes", "kipucontrol"))
      );

      return el(
        element.Fragment,
        null,
        el(blockEditor.InspectorControls, null, el(components.PanelBody, { title: __("Contenido", "kipucontrol") }, controls)),
        el("div", blockEditor.useBlockProps(), placeholder)
      );
    },
    save: function () {
      return null;
    },
  });
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n);

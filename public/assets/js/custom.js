function pruebaBusquedaOffice(e) {
  let datos = e.ragnosSearchData;
  console.log("Los datos de la busqueda por oficina", datos);
}

//si cambia el producto ajusta el precio unitario
// (el precio está en el mismo formulario que el buscador de producto)
function _productCodeOnSearch(control) {
  const price = control.closest("form")?.querySelector('input[name="priceEach"]');
  const msrp = control.ragnosSearchData?.MSRP;
  if (price && msrp !== undefined && msrp !== null) {
    price.value = msrp;
    price.dispatchEvent(new Event("input", { bubbles: true }));
  }
}

// con cada cambio en la tabla de detalles de ordenes
// recalcula el total de la orden
function _OrdenesdetallesOnChange(tabla) {
  const orden = document.querySelector("input[name='orderNumber']")?.value;
  if (!orden) return;
  getObject("tienda/ordenes/calculatotal", { orden: orden }, function (data) {
    const total = document.querySelector('input[name="total"]');
    if (total && data) total.value = data.total;
  });
}

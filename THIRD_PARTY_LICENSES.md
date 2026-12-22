# Third-party licenses / Licencias de terceros

Ragnos is released under the [MIT license](LICENSE). It includes the software and
data listed here, which keep their own licenses. If you redistribute Ragnos or an
application built with it, keep this file and the license files it links to.

Ragnos se publica con la [licencia MIT](LICENSE). Incluye el software y los datos
de esta lista, que conservan sus propias licencias. Si redistribuyes Ragnos o una
aplicación hecha con él, conserva este archivo y los textos de licencia que enlaza.

## Browser libraries / Librerías del navegador (`public/assets/`)

| Library / Librería | Version / Versión | License / Licencia | Copyright | Text / Texto |
| :-- | :-- | :-- | :-- | :-- |
| [AdminLTE](https://adminlte.io) (its CSS includes [Bootstrap](https://getbootstrap.com)) | 4.0.0-beta2 | MIT | ColorlibHQ; The Bootstrap Authors | [AdminLTE](public/assets/licenses/adminlte.LICENSE.txt), [Bootstrap](public/assets/lib/bootstrap/LICENSE) |
| [Animate.css](https://animate.style) | 4.1.1 | MIT | Daniel Eden | [LICENSE](public/assets/lib/animate/LICENSE) |
| [Apache ECharts](https://echarts.apache.org) (includes d3 code) | 6.1.0 | Apache-2.0; BSD-3-Clause (d3) | The Apache Software Foundation; Mike Bostock (d3) | [LICENSE](public/assets/licenses/echarts.LICENSE.txt), [NOTICE](public/assets/licenses/echarts.NOTICE.txt), [d3](public/assets/licenses/echarts-d3.LICENSE.txt) |
| ECharts world map (`world.js`) | 4.9.0 | Apache-2.0 | The Apache Software Foundation | [LICENSE](public/assets/licenses/echarts.LICENSE.txt) |
| [Bootstrap](https://getbootstrap.com) (JavaScript) | 5.3.2 | MIT | The Bootstrap Authors | [LICENSE](public/assets/lib/bootstrap/LICENSE) |
| [Bootstrap Icons](https://icons.getbootstrap.com) | 1.11.0 | MIT | The Bootstrap Authors | [LICENSE](public/assets/lib/bootstrap-icons/LICENSE) |
| [DataTables](https://datatables.net) with Responsive 4.0.2 and Select 4.0.1 | 3.0.2 | MIT | SpryMedia Limited | [LICENSE](public/assets/licenses/datatables.LICENSE.txt) |
| [Popper](https://popper.js.org) | 2.11.8 | MIT | Federico Zivolo | [LICENSE](public/assets/lib/popper/LICENSE.md) |
| [QR Code Generator](https://github.com/kazuhikoarase/qrcode-generator) | 2.0.4 | MIT | Kazuhiko Arase | [LICENSE](public/assets/licenses/qrcode-generator.LICENSE.txt) |
| [SortableJS](https://sortablejs.github.io/Sortable/) | 1.15.0 | MIT | All contributors to Sortable | [LICENSE](public/assets/lib/sortablejs/LICENSE) |
| [Swagger UI](https://swagger.io/tools/swagger-ui/) | 5.36.0 | Apache-2.0 | SmartBear Software Inc. | [LICENSE](public/assets/licenses/swagger-ui.LICENSE.txt), [NOTICE](public/assets/licenses/swagger-ui.NOTICE.txt), [bundled libraries](public/assets/js/swagger-ui-bundle.js.LICENSE.txt) |
| [SweetAlert2](https://sweetalert2.github.io) | 11.26.25 | MIT | Tristan Edwards & Limon Monte | [LICENSE](public/assets/lib/sweetalert2/LICENSE) |
| [Tom Select](https://tom-select.js.org) | 2.6.2 | Apache-2.0 | Brian Reavis and contributors | [LICENSE](public/assets/licenses/tom-select.LICENSE.txt) |

"QR Code" is a registered trademark of DENSO WAVE INCORPORATED.

## PHP packages / Paquetes de PHP (`vendor/`)

Installed by Composer; each package carries its license file in its own folder.
Exact versions are in `composer.lock` (`composer licenses` lists them).
Composer los instala y cada paquete trae su licencia en su carpeta.

| Package / Paquete | License / Licencia |
| :-- | :-- |
| [codeigniter4/framework](https://codeigniter.com) (also the base of `app/`, `public/index.php` and `spark`) | MIT |
| laminas/laminas-escaper | BSD-3-Clause |
| psr/log | MIT |
| symfony/yaml, symfony/deprecation-contracts, symfony/polyfill-ctype | MIT |

## Demo data / Datos de la demo (`sampledatabase/*/demo_classicmodels.sql`)

The store demo derives from the **Classic Models** sample database of the
[Eclipse BIRT](https://eclipse-birt.github.io/birt-website/) project, provided under
the Eclipse Foundation Software User Agreement
([Eclipse Public License 2.0](sampledatabase/LICENSE-EPL-2.0.txt)). Ragnos changed
it: added the `idPayment` and `idDetail` columns and ported it to six database engines.
The scripts are the source form of the data. They, and the SQLite database that ships in the ZIP package, keep that license.
It only affects the demo: an application without it doesn't include this data.

La demo de la tienda deriva de la base de ejemplo **Classic Models** del proyecto
Eclipse BIRT, publicada con el acuerdo de usuario de la Eclipse Foundation (Eclipse
Public License 2.0). Ragnos la modificó: agregó las columnas `idPayment` e `idDetail`
y la llevó a seis motores. Esos scripts conservan esa licencia. Solo afecta a la demo:
una aplicación sin ella no incluye estos datos.

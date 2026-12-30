# Demo del CRM FS con los cuatro roles

Todo lo que aparece en la demo es inventado: personas, empresas, RUT, correos (dominio `.example`), teléfonos y montos. Los datos salen de `herramientas/demo-datos.php` y se cargan con `php herramientas/demo.php` en una instalación de prueba. Las fechas se calculan desde el día de carga, así que la demo siempre se ve al día.

## El equipo

| Cuenta | Persona | Rol | Ve |
|---|---|---|---|
| mibarra | Marcela Ibarra | Gerente | Todo |
| rvaldes | Rodrigo Valdés | Subgerente Norte | Su cartera y la de Paula, Tomás, Camila y Diego |
| pcifuentes, therrera, crivas, dmorales | Paula Cifuentes, Tomás Herrera, Camila Rivas, Diego Morales | Ejecutivos Norte | Solo lo suyo |
| vlagos | Verónica Lagos | Subgerente Sur | Su cartera y la de Javier, Fernanda, Matías e Isidora |
| jnunez, fsoto, mcontreras, ivega | Javier Núñez, Fernanda Soto, Matías Contreras, Isidora Vega | Ejecutivos Sur | Solo lo suyo |
| admin.sistema | Admin Sistema | Administrador | Solo las cuentas, sin datos comerciales |

Las empresas y los contactos los ven todos. Prospectos, oportunidades, ofertas, actividades, tareas y facturas tienen dueño.

La cartera: 15 empresas (energía solar y eólica, transmisión, minería, hidrógeno verde, desalación, puertos, forestal, acuicultura, logística y retail), 21 contactos, 10 prospectos, 21 oportunidades con código OP y tipo de negocio, 9 ofertas, 6 facturas y metas mensuales por persona.

## Qué mostrar con cada cuenta

**Ejecutiva (Paula Cifuentes).** En Hoy y en Oportunidades aparecen solo sus 3 oportunidades. En Empresas ve las 15. Abre *Minera Altos de Quillagua*: la creó su subgerente y tiene oportunidades de otros ejecutivos, pero Paula solo ve la suya. Puede agregar un contacto, un sitio o una oportunidad a su nombre; si intenta cambiar el nombre de la empresa, el servidor no lo guarda y avisa. *Fotovoltaica Pampa Clara* la creó ella, así que esa sí la edita. Eliminar, no puede.

**Subgerente (Rodrigo Valdés).** Ve las 12 oportunidades de la subgerencia Norte, incluidas las de Paula, y puede cambiarlas o reasignarlas dentro de su equipo. En *Subestaciones del Sur* hay una oportunidad del Norte y dos del Sur: Rodrigo ve solo la del Norte. Verónica Lagos, con la misma empresa, ve solo las del Sur.

**Gerente (Marcela Ibarra).** Ve las 21 oportunidades y las metas de todos. Puede traspasar oportunidades entre personas de cualquier equipo. Es la única que elimina o fusiona empresas y contactos, y la que lleva la configuración, las metas y el traspaso de carteras (Configuración).

**Administrador (admin.sistema).** Entra directo a Cuentas: quién está activo, quién no ha entrado nunca, quién está bloqueado y el último ingreso de cada uno. Crea cuentas y reinicia claves y segundos factores. No ve empresas, oportunidades ni montos. Si crea una cuenta de gerente, a Marcela le aparece un aviso. En Registro están los accesos y los cambios de cuentas, y en Respaldos genera uno o vuelve a uno anterior, sin poder abrirlos. Si desactiva a alguien con cartera, Marcela ve el aviso y decide a quién se la traspasa.

**Primer ingreso (Isidora Vega).** Su cuenta aún no se ha usado: al entrar con la clave temporal se le pide una clave propia y activar el segundo factor.

## Selector de alcance y metas por equipo

El gerente y los subgerentes tienen un selector de alcance en Oportunidades (Kanban y tabla), Prospectos, Actividades y Reportes. El gerente elige entre toda la gerencia, una subgerencia o una persona; el subgerente, entre su subgerencia completa, su cartera propia o uno de sus ejecutivos. El ejecutivo no tiene selector: ve lo suyo. El selector solo achica lo que el rol ya ve; lo de otros equipos no llega al navegador.

En Reportes → Oportunidades, la tabla «Metas por persona y equipo» muestra la meta mensual de cada persona, lo logrado en el mes y en el año, y los totales: la subgerencia suma a su subgerente y sus 4 ejecutivos, y la gerencia suma las dos subgerencias. En la demo la meta de la subgerencia Norte es de $192 MM al mes, la del Sur de $178 MM y la de la gerencia de $370 MM.

Para mostrarlo: entra como Marcela Ibarra, abre Reportes, cambia el selector a «Subgerencia Sur» y después a «Paula Cifuentes». Luego entra como Rodrigo Valdés: el selector solo ofrece el Norte.

## Campos de la planilla de Oportunidades 2027

La base de datos guarda cada oportunidad con los mismos campos del Excel de Oportunidades 2027: vertical, KAM, tipo de venta, origen, fechas, los montos por servicio (SSFF, SSII y SSEE), márgenes, lo adjudicado, CHAB, pricing y observaciones. Las columnas calculadas (meses de facturación, aporte 2027, potencial ponderado, comisión proyectada, «Faltan datos» y las demás) las calcula el CRM con las fórmulas de la planilla y no se escriben.

Las abiertas valen su **Aporte facturación 2027**; las de Booking, el **valor del contrato**. Las etapas son siete, con probabilidad fija: Pipeline 10 %, Upside 30 %, Forecast 70 %, Adjudicado 90 %, Booking 100 %, No adjudicado y Desierto 0 %.

Para mostrarlo: entra como Rodrigo Valdés y arrastra «CCTV y perimetral Parque FV Pampa Clara» de Pipeline a Upside. Pide la fecha de la propuesta y el código de Presale u Oferta (o deja una tarea para pedirlo). Un código que ya usa otra oportunidad no se acepta. Con Verónica Lagos se ve una tarjeta ámbar, «Falta 1 dato».

## Carga inicial desde Excel

El CRM trabaja solo con su base de datos. El Excel entra una vez por persona, para el arranque: el gerente lo sube en Configuración → Carga inicial, revisa la vista previa y confirma. Crea las oportunidades (con código OP y el ID del Excel guardado), sus empresas y sus reuniones a nombre de esa persona. El servidor rechaza una segunda carga y la de alguien que no sea gerente.

## Exportar la planilla 2027

En Oportunidades y en Reportes, «Exportar planilla 2027» descarga un Excel con las hojas Oportunidades (columnas A a AZ, más el código OP y la empresa) y Reuniones. Sale lo que la persona ve con el alcance elegido: Paula exporta sus 3 oportunidades, Rodrigo las 12 del Norte y Marcela las 21.

## Descargar la base de datos

El gerente tiene en Reportes el botón «Descargar base de datos»: un Excel con una hoja por tabla (personas, empresas, sitios, contactos, prospectos, oportunidades, cambios de etapa, reuniones, actividades, tareas y facturas), relacionadas por sus ID, para analizarla en Excel, Power BI u otra herramienta. Incluye a toda la gerencia, sin importar el selector, y cada descarga queda en la auditoría. No lleva usuarios de ingreso, claves ni segundos factores. En la demo publicada el visor puede bloquear la descarga.

## Lo que la demo todavía no muestra

- **Joan por usuario** (fase posterior).

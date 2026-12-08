# Manual de Usuario y Guía de Operación — Centinela

| Versión Doc | Fecha | Autor / Rol | Resumen de cambios |
| :---: | :---: | :--- | :--- |
| **`v1.1.0`** | 2026-12-08 | Equipo Centinela | 5.º rol `Administrador del Sistema` (`/personal`), **2FA TOTP RFC 6238 obligatorio**, recuperación por correo, `/sala-de-espera` pública sin PII (WebSockets Reverb + aviso sonoro), tickets anonimizados (`H-10`), capa de **17 CAPS reales** en mapa y rutas en español |
| **`v1.0.0`** | 2026-11-28 | Valeria Budiño | Manual operativo inicial ilustrado (19 capturas) para 4 roles del CAPS |

**Sistema de Gestión de Triage Digital y Alerta Temprana Epidemiológica para CAPS**

| | |
| :--- | :--- |
| **Destinatarios** | Personal de mesa de entrada, enfermería de triage, médicos de guardia, dirección y administración del CAPS |
| **Versión del sistema** | Nodo local CAPS `v1.1.0` (Laravel 13.45 + Livewire 4.4 + Laravel Reverb), diciembre de 2026 |
| **Datos de las capturas** | Todos los pacientes, DNI, teléfonos y domicilios que aparecen en las imágenes son **ficticios**, cargados en una base de demostración |

---

## Índice

1. [Antes de empezar](#1-antes-de-empezar)
2. [Ingreso al sistema y doble autenticación (2FA)](#2-ingreso-al-sistema-y-doble-autenticación-2fa)
3. [Mesa de entrada: admisión y triage inicial](#3-mesa-de-entrada-admisión-y-triage-inicial)
4. [Enfermería: seguimiento y reclasificación del triage](#4-enfermería-seguimiento-y-reclasificación-del-triage)
5. [Médico de guardia: cola de atención y consultorio](#5-médico-de-guardia-cola-de-atención-y-consultorio)
6. [Dirección: alertas epidemiológicas y configuración](#6-dirección-alertas-epidemiológicas-y-configuración)
7. [Administración del sistema (`/personal`) y Sala de Espera pública (`/sala-de-espera`)](#7-administración-del-sistema-personal-y-sala-de-espera-pública-sala-de-espera)
8. [Situaciones especiales](#8-situaciones-especiales)
9. [Buenas prácticas de confidencialidad](#9-buenas-prácticas-de-confidencialidad)
10. [Preguntas frecuentes](#10-preguntas-frecuentes)

---

## 1. Antes de empezar

### 1.1. Qué hace Centinela
Centinela ordena la sala de espera **por gravedad clínica y no por orden de llegada**, usando el Sistema Manchester de Triage (MTS). Además, con los diagnósticos que registran los médicos y los datos del clima, avisa a la dirección cuando un barrio muestra señales de un posible brote (por ejemplo, de dengue).

### 1.2. Los 5 niveles de prioridad Manchester

| Nivel | Color | Significado | Espera máxima |
| :---: | :--- | :--- | :---: |
| 1 | Rojo | Emergencia / reanimación | Inmediata |
| 2 | Naranja | Muy urgente | 10 minutos |
| 3 | Amarillo | Urgente | 60 minutos |
| 4 | Verde | Poco urgente | 120 minutos |
| 5 | Azul | No urgente | 240 minutos |

### 1.3. Qué puede hacer cada rol

| Tarea | Mesa de entrada | Enfermería | Médico | Dirección | Administración |
| :--- | :---: | :---: | :---: | :---: | :---: |
| Registrar pacientes y abrir el triage (`/pacientes/nuevo`) | Sí | Sí | — | Sí | — |
| Consultar el padrón de pacientes (`/pacientes`) | Sí | Sí | — | Sí | — |
| Editar signos vitales y reclasificar (`/triage`) | — | Sí | Sí | Sí | — |
| Llamar pacientes y atender en consultorio (`/consultas`) | — | — | Sí | Sí | — |
| Ver alertas epidemiológicas y mapa (`/inicio`) | — | Sí | Sí | Sí | — |
| Configurar umbrales epidemiológicos (`/epidemiologia/configuracion`) | — | — | — | Sí | — |
| Alta, edición de rol, reseteo 2FA y baja lógica (`/personal`) | — | — | — | — | Sí |

Además, la pantalla pública **`/sala-de-espera`** funciona sin inicio de sesión para proyectores o televisores de la sala de espera (mostrando únicamente número de ticket `TR-XXXXX`, prioridad y estado sin ningún dato identificatorio). El menú lateral puede alternarse entre modo expandido, colapsado o inteligente y muestra solo las opciones de tu rol.

### 1.4. Requisitos
- Una computadora o tablet conectada a la **red interna del CAPS** (o el entorno web TLS desplegado en producción). No hace falta internet para admitir, clasificar ni atender.
- Un navegador actualizado (Chrome, Edge o Firefox).
- Una cuenta de usuario provista por el **Administrador del Sistema** (`/personal`). No existe registro libre de cuentas (`/register` → `404`), ni autoeliminación de cuenta (`/perfil` → `404`).

---

## 2. Ingreso al sistema y doble autenticación (2FA)

1. Abrí el navegador y entrá a `/ingresar` en la dirección del servidor del CAPS (por ejemplo `https://caps.centinelafsa.site/ingresar` en producción).
2. Escribí tu **correo electrónico** y tu **contraseña** (podés alternar la visibilidad con el ícono de ojo), y presioná **Ingresar**.
3. **Cambio obligatorio de clave inicial (`H-02`):** si es una cuenta nueva o provista con contraseña temporal en producción, el sistema te pedirá definir tu contraseña personal en `/cambiar-contrasena`.
4. **Doble autenticación (2FA TOTP) obligatoria en los 5 roles:**
   - En el primer ingreso (`/autenticacion/configurar`), el sistema genera localmente un **código QR SVG offline** para escanear con tu app autenticadora (Google Authenticator, Aegis, FreeOTP, etc.) junto con códigos de recuperación de un solo uso para guardar en lugar seguro.
   - En cada inicio de sesión posterior (`/autenticacion/verificar`), ingresá el código de 6 dígitos de tu autenticador (o un código de recuperación si cambiaste de equipo). La sesión permanece activa durante **8 horas (`480 min`)** para cubrir el turno completo de guardia sin fricciones.
5. El sistema te lleva a la pantalla de inicio de tu rol.

![Pantalla de ingreso](img/01-login.png)

> **Importante:** después de **5 intentos fallidos** (tanto en ingreso como en 2FA) la cuenta queda bloqueada durante un minuto; la pantalla `429` se **desbloquea automáticamente en tiempo real** al cumplirse el plazo. Si olvidaste tu contraseña, podés usar **¿Olvidaste tu contraseña?** (`/recuperar-contrasena`) por correo electrónico (manteniendo intacto tu 2FA obligatorio) o pedir al Administrador del Sistema que la restablezca desde `/personal`.

Para salir, usá **Cerrar sesión** al pie del menú lateral o en la barra superior siempre que te alejes de una computadora compartida.

---

## 3. Mesa de entrada: admisión y triage inicial

La admisión registra al paciente **y** su primera evaluación de triage en una sola operación.

### 3.1. Registrar un paciente
1. En el menú, elegí **Nuevo paciente**.
2. Escribí el **DNI** (solo números, sin puntos). Si el paciente ya está en el padrón, el sistema completa sus datos automáticamente.
3. Completá **fecha de nacimiento, nombre, apellido, género, domicilio** y elegí el **barrio de residencia** en la lista (podés escribir para buscarlo). El teléfono es opcional.

![Formulario de admisión completo](img/03-admision-formulario.png)

4. Cargá los **6 signos vitales**: temperatura, presión sistólica y diastólica, frecuencia cardíaca, frecuencia respiratoria y saturación de oxígeno. Son obligatorios.
5. Describí el **motivo de consulta** con las palabras del paciente: síntomas, cuándo empezaron y cómo evolucionaron.
6. Marcá los **discriminadores clínicos** que observes. Están agrupados por color.

A medida que cargás los datos, el recuadro de la derecha muestra la **clasificación sugerida**, el tiempo máximo de espera y el **criterio determinante**, es decir, el hallazgo que definió el color.

![Discriminadores y clasificación sugerida](img/04-admision-discriminadores.png)

7. Presioná **Registrar paciente**.

### 3.2. Entregar el ticket
Al registrar, aparece el **ticket de triage** con el número de atención (por ejemplo `TR-00001`), las **iniciales** del paciente, los **últimos 3 dígitos del DNI (`***DNI`)** (minimización por **Ley N.º 25.326 · H-10**), el color asignado, la espera máxima y la posición estimada en la fila.

![Ticket de triage](img/05-admision-ticket.png)

- **Imprimir:** entrega el ticket térmico en papel (80 mm) al paciente sin exponer nombre completo ni DNI íntegro.
- **Cerrar:** vuelve al formulario. Con **Registrar otro** cargás el siguiente paciente.

Explicale al paciente que **se lo llama por su número `TR-XXXXX` en la pantalla de sala de espera según la gravedad**, no por orden de llegada.

### 3.3. Consultar el padrón
En **Admisión** se ve el padrón local del CAPS. Podés buscar por DNI, nombre o apellido. La etiqueta **En atención** indica que el paciente tiene un triage en curso: el sistema impide de forma atómica (`DB` + transacción) abrirle otro hasta que termine el actual.

![Padrón de pacientes](img/06-padron.png)

---

## 4. Enfermería: seguimiento y reclasificación del triage

### 4.1. Pacientes en espera
En **Triage MTS**, la pestaña **En espera** lista a los pacientes ordenados por prioridad y, dentro de cada color, por hora de llegada. Cada tarjeta muestra el número de ticket, el color, los signos vitales y el motivo de consulta.

![Pacientes en espera](img/07-triage-espera.png)

### 4.2. Editar signos vitales (re-evaluación)
Si el estado del paciente cambia mientras espera:
1. Presioná **Editar** en su tarjeta.
2. Actualizá signos vitales, motivo de consulta o discriminadores. La clasificación sugerida se recalcula en el momento.
3. Presioná **Guardar cambios del triage**. Si la prioridad cambia, el cambio **queda auditado automáticamente**.

![Re-evaluación de un triage](img/08-triage-edicion.png)

### 4.3. Reclasificar por criterio clínico (*Clinical Override*)
Cuando tu juicio clínico no coincide con la clasificación del sistema:
1. Presioná **Reclasificar** en la tarjeta del paciente.
2. Elegí el **nuevo nivel MTS**.
3. Escribí la **justificación clínica**.
4. Presioná **Reclasificar**.

![Ventana de reclasificación](img/09-override-modal.png)

> **Justificación diferida:** en una emergencia crítica (paro, shock) marcá **Justificación diferida**. El nuevo nivel se guarda al instante y la justificación se completa después.

Cada reclasificación queda registrada en una **bitácora de auditoría que no se puede modificar ni borrar**, con tu usuario, la prioridad original, la nueva y el motivo. La tarjeta muestra la etiqueta **Auditado** y la cola se reordena de inmediato.

![Cola reordenada después de reclasificar](img/10-triage-reclasificado.png)

### 4.4. Historial
La pestaña **Historial** muestra las atenciones ya completadas, con su color final y la marca de auditoría si hubo reclasificación. Desde ahí podés volver a ver o imprimir el ticket.

![Historial de triage](img/17-triage-historial.png)

---

## 5. Médico de guardia: cola de atención y consultorio

### 5.1. La cola de atención
En **Consultas** se ve la cola en tiempo real impulsada por **WebSockets (Laravel Reverb)** con respaldo silencioso ante cortes locales: **no hace falta recargar la página**, los nuevos ingresos, reclasificaciones y cierres aparecen al instante en `/consultas`, `/triage` y `/sala-de-espera`.
- Arriba, los contadores **En espera**, **Llamados** y **En consulta**.
- Cada paciente muestra su color, el **tiempo que le queda** para no superar la espera máxima y sus signos vitales.
- **Rojo y naranja siempre encabezan la lista.**

### 5.2. Llamar a un paciente
1. Presioná **Llamar a consultorio** en el paciente que corresponda.
2. El paciente pasa al bloque **Llamados a consultorio**, donde tenés tres opciones:
   - **Ingresar a consulta:** abre el consultorio.
   - **Volver a espera:** lo devuelve a la cola sin perder su lugar original.
   - **Cancelar / Ausente:** si no se presentó o se retiró.

![Paciente llamado a consultorio](img/12-cola-llamado.png)

### 5.3. Atender en el consultorio
El consultorio muestra la ficha del paciente: datos, signos vitales, motivo de consulta y los discriminadores que se usaron en el triage.

![Consultorio](img/13-consultorio.png)

### 5.4. Cerrar la consulta
1. Elegí el **diagnóstico presuntivo**. Es obligatorio. Los diagnósticos marcados con **Vigilancia epidemiológica** alimentan las alertas de la dirección:
   - Síndrome febril inespecífico
   - Sospecha de dengue
   - Infección respiratoria aguda
2. Elegí el **resultado de la atención**: alta / tratamiento ambulatorio, o derivación a hospital (SIPEC).
3. Opcionalmente, escribí **notas clínicas** e **indicaciones**.
4. Presioná **Cerrar consulta**.

![Cierre de la consulta](img/15-consultorio-cierre.png)

Si intentás cerrar sin diagnóstico, el sistema lo indica en rojo junto a la lista y lleva la pantalla hasta el aviso:

![Aviso de diagnóstico faltante](img/14-consultorio-error.png)

Al cerrar, volvés a la cola y el paciente deja de figurar como activo.

![Cola después del cierre](img/16-cola-tras-cierre.png)

> Si abrís un consultorio de un paciente que ya no está en consulta (por ejemplo, porque otro médico lo cerró), el sistema lo avisa en pantalla y ofrece **Volver a la cola**.

---

## 6. Dirección: alertas epidemiológicas y configuración

### 6.1. Panel de alertas
La pantalla de **Inicio** de la dirección (también visible para médicos y enfermería) muestra el panel **Alertas epidemiológicas**. Usa **solo datos agregados por barrio**: nunca muestra nombres ni DNI.
- **Avisos de color:**
  - Rojo: barrios en riesgo alto según el modelo predictivo.
  - Amarillo: casos febriles por encima del umbral, o lluvias acumuladas por encima del umbral.
- **Métricas de 7 días:** casos febriles, consultas cerradas, barrios en riesgo alto y fecha de la última predicción.
- **Ranking de barrios** ordenado por riesgo.
- **Tendencia febril de 14 días:** pasá el mouse o tocá una barra para ver los casos de ese día.
- **Clima reciente:** lluvia y temperaturas de Formosa Capital.

![Panel de alertas epidemiológicas](img/19-dashboard-alertas.png)

### 6.2. Detalle de un barrio
Tocá un barrio del ranking (o su polígono en el mapa) para abrir el detalle. Muestra:
- nivel de riesgo y probabilidad;
- casos febriles y consultas de 7 días;
- tendencia del barrio y clima;
- **recomendaciones operativas**, como bloqueo de foco, descacharrado o refuerzo de la guardia febril.

Se cierra con **Cerrar**, con la **X**, con la tecla **Escape** o haciendo clic fuera de la ventana.

![Detalle del barrio](img/21-detalle-barrio.png)

### 6.3. Mapa epidemiológico
Debajo del panel está el **mapa de Formosa Capital**, con los **113 barrios oficiales** coloreados según su nivel de riesgo (verde bajo, amarillo moderado, rojo alto) y los **17 CAPS reales georreferenciados** (con halo pulsante destacando el **nodo local** del establecimiento).
- Pasá el cursor sobre un barrio o efector para ver su información, o hacé clic en un barrio para abrir el mismo detalle del punto anterior.
- **Coropletas** y **Mapa de calor** alternan entre colorear barrios y mostrar la concentración de casos febriles.
- **Centrar Formosa** vuelve a la vista inicial y **Actualizar** recarga los datos (junto al indicador de estado de conexión con el Hub Analítico).

![Mapa epidemiológico por barrios](img/20-mapa-barrios.png)

> El mapa base necesita internet para descargar las calles de OpenStreetMap. Sin conexión, las demás funciones del CAPS siguen operando con normalidad.

### 6.4. Configuración epidemiológica (solo dirección)
En **Epidemiología** se ajustan los parámetros de alerta:

| Parámetro | Valor recomendado | Qué controla |
| :--- | :---: | :--- |
| Umbral de lluvia acumulada | 40 mm | Lluvia que activa el aviso ambiental |
| Ventana de desfase lluvia-casos | 10 días | Días de lluvia que se suman (entre 7 y 14, ciclo del mosquito *Aedes aegypti*) |
| Umbral de casos febriles por barrio | 5 casos | Casos febriles en 7 días que activan el aviso de un barrio |
| Probabilidad de alerta alta | 0,70 | Probabilidad del modelo a partir de la cual el riesgo es alto |

- **Guardar parámetros** aplica los cambios.
- **Restaurar recomendados** vuelve a los valores de la tabla.
- **Sincronizar**, en el recuadro de clima, descarga los datos meteorológicos en el momento. Igualmente, el sistema los actualiza solo una vez por día.

![Configuración epidemiológica](img/18-configuracion-epidemiologica.png)

---

## 7. Administración del sistema (`/personal`) y Sala de Espera pública (`/sala-de-espera`)

### 7.1. Gestión de personal (solo `Administrador del Sistema`)
En `/personal` el Administrador del Sistema gestiona las cuentas autorizadas del CAPS (sin registro abierto ni auto-eliminación):
- **Alta de usuario:** asigna nombre, correo institucional, rol (entre los 5 roles) y una **contraseña temporal** con cambio obligado al primer ingreso.
- **Cambio de rol, restablecimiento de clave o reseteo de 2FA:** útil ante pérdida de dispositivo autenticador o rotación de funciones.
- **Baja lógica (`deactivated_at`):** desactiva el acceso de inmediato sin borrar al usuario ni perder el historial médico-legal de triages, auditorías y consultas registradas.

### 7.2. Pantalla pública de Sala de Espera (`/sala-de-espera`)
Diseñada para un monitor o televisor de la sala de espera **sin inicio de sesión** y con **cero datos personales identificatorios (Ley N.º 25.326)**:
- Muestra únicamente: **N.º de Ticket (`TR-XXXXX`)**, orden en fila (`#1`, `#2`…), nivel y color **MTS**, estado (*Llamado a consultorio* o *En espera*) y espera estimada dinámica.
- Se actualiza instantáneamente vía **Laravel Reverb** (o respaldo automático cada pocos segundos si el servidor WebSocket está inactivo).
- Incluye botón opcional para activar o silenciar el **aviso sonoro offline** (Web Audio API) cada vez que un médico llama a un paciente.

---

## 8. Situaciones especiales

| Situación | Qué pasa | Qué hacer |
| :--- | :--- | :--- |
| **Se corta internet** | Admisión, triage, cola, `/sala-de-espera`, 2FA local y consultorio **siguen funcionando** porque todo corre en el servidor del CAPS. | Nada. Los datos disociados para la analítica se envían solos mediante *Outbox* cuando vuelve la conexión. |
| **No se pudo actualizar el clima** | El panel muestra los últimos datos guardados (hasta 7 días). | Reintentá más tarde con **Sincronizar** en Epidemiología. |
| **El paciente ya tiene un triage abierto** | El sistema impide abrir otro duplicado (incluso ante clics simultáneos). | Buscalo en **Triage MTS** o en el padrón y continuá ese ingreso. |
| **Un paciente se retira sin ser atendido** | — | El médico usa **Cancelar / Ausente**. El paciente queda libre para una nueva admisión. |
| **El paciente empeora en la sala de espera** | — | Enfermería usa **Editar** (nuevos signos vitales) o **Reclasificar**. La cola y `/sala-de-espera` se actualizan al instante. |
| **Un operador pierde su celular 2FA o clave temporal** | No puede completar el segundo factor. | Pedir al **Administrador del Sistema** (`/personal`) que restablezca la contraseña o reinicie el 2FA de la cuenta. |
| **Se cae el servidor del CAPS** | Ninguna pantalla responde. | Avisá a la dirección o al soporte técnico. Registrá en papel y cargá luego. |

---

## 9. Buenas prácticas de confidencialidad

Los datos de los pacientes están protegidos por la **Ley N° 25.326** y por el **secreto profesional**.
- **Cerrá sesión** al dejar la computadora, sobre todo en equipos compartidos de admisión y triage.
- **No compartas tu usuario, contraseña ni códigos 2FA.** Todo lo que se hace con tu cuenta queda a tu nombre en la auditoría inmutable.
- **No dejes tickets impresos** en lugares visibles; aunque minimizan la identidad mostrando solo turno `TR-XXXXX`, iniciales y `***DNI`, siguen indicando prioridad clínica.
- **No saques fotos** de la pantalla clínica ni copies datos de pacientes a otros medios.
- Los datos que salen del CAPS hacia el Hub epidemiológico van **disociados mediante lista blanca y catálogo cerrado**, sin DNI, nombre, teléfono, domicilio ni texto libre.

---

## 10. Preguntas frecuentes

**¿Puedo crearme una cuenta?**
No. Solo el **Administrador del Sistema** da de alta cuentas en `/personal` y exige configurar 2FA TOTP en el primer acceso.

**¿Por qué un paciente que llegó después fue atendido antes?**
Porque tiene una prioridad Manchester más alta. Dentro de un mismo color se respeta el orden de llegada.

**¿Puedo deshacer una reclasificación?**
Podés volver a reclasificar al nivel anterior, pero **ambos cambios quedan registrados**: la auditoría es inmutable tanto en la aplicación como en la base de datos PostgreSQL.

**¿Qué diagnósticos cuentan para las alertas?**
Síndrome febril inespecífico, sospecha de dengue e infección respiratoria aguda.

**¿El panel de alertas o `/sala-de-espera` muestran pacientes?**
No. El panel muestra únicamente cantidades agregadas por barrio, y la sala de espera pública muestra solo `TR-XXXXX`, nivel MTS y estado.

**¿Cada cuánto se actualizan la cola y las alertas?**
Las pantallas operativas y `/sala-de-espera` se actualizan en tiempo real mediante **Laravel Reverb**, con respaldo silencioso ante cortes; el nivel de riesgo barrial se recalcula con cada sincronización con el Hub analítico.

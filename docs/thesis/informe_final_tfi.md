<!--
Informe final del Trabajo Integrador Final (TIF).
Estructura según la "Plantilla de Informe Final TIF" de la cátedra.
Formato de entrega (a aplicar al exportar a PDF): Arial o Calibri 11 pt, interlineado 1,5,
márgenes de 2,5 cm, numeración de páginas, extensión de 20 a 30 páginas sin anexos.
Pendiente visual previo a la exportación PDF definitiva: insertar logo oficial de la UTN en portada.
-->

# Portada

**[Logo de la Universidad Tecnológica Nacional]**

**Universidad Tecnológica Nacional — Facultad Regional Resistencia**
Extensión Áulica Formosa Capital (IPP)

## Centinela: Sistema de Gestión de Triage Digital y Alerta Temprana Epidemiológica para Centros de Atención Primaria de la Salud (CAPS)

| | |
| :--- | :--- |
| **Autores** | Budiño, Valeria · González, Enrique Maximiliano · Pineda, Antonio Gabriel |
| **Director/Tutor** | Mg. Federico Horacio Britez |
| **Carrera** | Tecnicatura Universitaria en Programación |
| **Asignatura** | Trabajo Integrador Final (TIF) |
| **Versión del informe** | `v1.1.0` — Versión final corregida post-devolución docente y despliegue productivo |
| **Lugar y año** | Formosa, diciembre de 2026 |

### Control de versiones

| Versión | Fecha | Autor / Rol | Resumen de cambios |
| :---: | :---: | :--- | :--- |
| **`v1.1.0`** | 2026-12-08 | Equipo Centinela | Subsanación integral de devolución docente (citas APA, 27 fuentes, DER/SQL, trazabilidad, matriz de confusión ML, indicadores por objetivo y usabilidad) + estado final (5 roles `/personal`, 2FA TOTP obligatorio, WebSockets Reverb y `/sala-de-espera`, 17 CAPS, cierre técnico `H-01`–`H-13`, `0` avisos `composer audit`, `759` pruebas y despliegue productivo en `centinelafsa.site`) |
| **`v1.0.0`** | 2026-11-30 | Equipo Centinela | Entrega inicial de cierre Sprints 1–8 (`646` pruebas base, 4 roles, corte Code Freeze) |

> **Aviso Institucional y Alcance Clínico (Observación Académica Obligatoria):** **Centinela** es un desarrollo funcional de carácter **estrictamente académico** (Trabajo Integrador Final de TUP — UTN FRRe) y **no está habilitado para operar como sistema clínico productivo** con datos reales sin completar previamente las obligaciones organizativas pendientes documentadas en la auditoría de Ley N.º 25.326 (`H-08` y `H-09`: inscripción ante AAIP, política formal de 10 años y circuito ARCO) y su validación en entorno sanitario real. Asimismo, el algoritmo del **Sistema Manchester de Triage (MTS)** integrado constituye exclusivamente una **herramienta de soporte a la priorización** y **en ningún caso sustituye el criterio ni la decisión del profesional sanitario**, quien conserva siempre la facultad de reclasificación mediante *Clinical Override* auditado.

---

## Índice

1. Resumen y palabras clave
2. Introducción
3. Planteo del problema y justificación
4. Objetivos y alcance
5. Marco teórico y estado del arte
6. Metodología y planificación
7. Desarrollo e implementación
8. Resultados y pruebas
9. Conclusiones y trabajos futuros
10. Bibliografía
11. Anexos

---

## 1. Resumen y Palabras Clave

En los Centros de Atención Primaria de la Salud (CAPS) de Formosa Capital conviven dos problemas: los pacientes se atienden por orden de llegada y no por gravedad clínica, y los brotes de dengue se detectan cuando ya saturaron las guardias. Este trabajo presenta **Centinela**, una plataforma web distribuida con arquitectura *Edge-to-Hub* que aborda ambos problemas.

El **nodo local** (Laravel 13, Livewire 4, Laravel Reverb y PostgreSQL 18 con PostGIS) corre en cada CAPS sin depender de internet. Integra autenticación de cinco roles con doble factor TOTP obligatorio, gestión interna de personal, admisión con prevención atómica de duplicados, clasificación automática bajo el Sistema Manchester de Triage (MTS), pantalla pública de sala de espera sin datos personales, cola médica en tiempo real y consultorio estandarizado. Toda reclasificación manual (*Clinical Override*) queda en una bitácora inmutable protegida por trigger PostgreSQL.

Al cerrarse una consulta, un evento disociado (lista blanca y catálogo cerrado de síntomas, sin DNI, nombre ni domicilio) viaja por el patrón *Outbox* hacia un **Hub analítico** en FastAPI. Allí, un modelo *Random Forest* (Scikit-Learn) combina casos febriles con clima de Open-Meteo para estimar el riesgo en los 113 barrios oficiales y visualizar alertas junto a los 17 CAPS reales en Leaflet.js.

El proyecto cerró 8 sprints (266 puntos de historia), desplegó una réplica HTTPS productiva en VPS y está respaldado por 759 pruebas automatizadas en verde (PHPUnit, pytest y Node), un *recall* del 89,7 % en riesgo alto sobre datos sintéticos y auditorías técnicas completas de Ley N.º 25.326, OWASP y *Green Software*.

**Palabras clave:** triage Manchester, vigilancia epidemiológica, dengue, arquitectura Edge-to-Hub, aprendizaje automático, protección de datos personales.

---

## 2. Introducción

### 2.1. Contextualización
Los CAPS son el primer nivel de contacto entre la comunidad y el sistema público de salud de Formosa. Distribuidos en barrios como San Miguel, Circuito Cinco, La Nueva Formosa o San Francisco, absorben una alta demanda de atención espontánea, guardia y seguimiento preventivo. Formosa, además, se ubica en una región subtropical con circulación recurrente de dengue y otras arbovirosis, cuya dinámica depende de las lluvias y la temperatura, que favorecen la reproducción del mosquito *Aedes aegypti* (World Health Organization [WHO], 2009).

### 2.2. Planteo general del problema
En la práctica cotidiana de los CAPS —contrastada durante este trabajo mediante un relevamiento de campo con personal de enfermería del CAPS "Dr. Luis María Codda" (Barrio Bernardino Rivadavia)—, la clasificación inicial se realiza de manera empírica sin un protocolo informatizado en tiempo real y los registros diarios de guardia dependen de planillas en papel que luego deben transcribirse al sistema provincial ante cada corte de red o energía. Esto dificulta priorizar de forma transparente a quien está más grave y, a la vez, desaprovecha una fuente de datos valiosa: cada consulta por fiebre en un barrio es una señal temprana de un posible brote, pero esa señal no se cruza de forma sistemática con las condiciones climáticas que lo anticipan.

### 2.3. Justificación académica, técnica y social
- **Académica:** el proyecto integra los saberes de la carrera: programación cliente-servidor, bases de datos relacionales y geoespaciales, análisis de datos, metodología de sistemas, gestión ágil y legislación.
- **Técnica:** combina tecnologías modernas exigidas por la cátedra (inteligencia artificial, geolocalización y consumo de APIs) en una arquitectura distribuida resiliente a cortes de conectividad.
- **Social:** apunta a reducir la espera de los casos graves, ordenar la sala de espera de forma transparente y dar a las autoridades sanitarias una herramienta preventiva frente al dengue, sin exponer la identidad de los vecinos.

### 2.4. Alcance general
Se desarrolló el nodo operativo completo del CAPS (admisión, triage, cola médica, consultorio y panel epidemiológico), el Hub analítico (ingesta de telemetría, modelo predictivo e inferencia) y la integración entre ambos, junto con la documentación de cumplimiento normativo, el manual de usuario y este informe. El detalle de lo incluido y lo excluido se presenta en la sección 4.3.

---

## 3. Planteo del Problema y Justificación

### 3.1. Definición del problema
El proyecto aborda dos problemas interconectados:

1. **Saturación, opacidad y doble carga en la sala de espera.** Sin un triage sistematizado ni visibilidad de turnos, la asignación de la consulta suele responder al orden de llegada o al criterio empírico no protocolizado del personal de turno. Un paciente con dolor torácico puede esperar detrás de un control de rutina, mientras los cuadros leves generan reclamos frecuentes hacia enfermería. En días de brote el volumen de guardia puede duplicarse respecto de la demanda habitual (~35 pacientes por turno), agravado por la doble carga en papel y sistema ante fallas de conectividad.
2. **Detección tardía de brotes.** Actualmente la notificación de cuadros sospechosos requiere completar manualmente la Ficha de Síndrome Febril Inespecífico (SFI) y no existe un cruce informatizado entre el motivo de consulta por barrio y las condiciones climáticas predisponentes. Los brotes se advierten cuando la guardia ya está colapsada, y no en la ventana de 7 a 14 días posterior a las lluvias en la que todavía es posible intervenir con descacharrado y bloqueo de foco.

### 3.2. Importancia y relevancia
El triage estructurado es la práctica estándar para priorizar la atención de urgencia. El Sistema Manchester define cinco niveles con tiempos máximos de espera y es ampliamente utilizado (Mackway-Jones et al., 2014). La vigilancia epidemiológica temprana, a su vez, permite pasar de una respuesta reactiva a una preventiva. Unir ambos mundos aprovecha el registro clínico cotidiano como insumo de vigilancia, sin carga administrativa adicional para el personal.

### 3.3. Viabilidad
- **Técnica:** todas las tecnologías elegidas son de código abierto y maduras: Laravel, PostgreSQL/PostGIS, FastAPI, Scikit-Learn, Leaflet.js y Open-Meteo. El nodo local consume unos 159 MiB de memoria (Green Software Report del proyecto), por lo que puede correr en equipamiento de oficina existente.
- **Temporal:** el plan de trabajo previó 285 horas en 8 sprints semanales (95 horas por integrante), entre el 13/10/2026 y el 08/12/2026.
- **De recursos:** no requiere licencias comerciales. La API de Open-Meteo es de acceso abierto y el despliegue se realiza con Docker.

### 3.4. Limitaciones y restricciones
- **Sin datos clínicos reales ni convenio institucional.** El proyecto es de inventiva propia; si bien se realizó una entrevista de relevamiento operativo con personal de enfermería del CAPS "Dr. Luis María Codda" para validar los requerimientos de dominio, no existió convenio formal ni acceso a historias clínicas reales. El modelo predictivo se entrenó con datos sintéticos generados con un desfase biológico realista, y su desempeño debe validarse con series epidemiológicas reales antes de usarse para decisiones sanitarias.
- **Marco legal.** Los datos de salud son sensibles (Ley N° 25.326, art. 2). La arquitectura debía garantizar que los datos identificatorios nunca salgan del CAPS.
- **Conectividad.** Los CAPS pueden sufrir cortes de internet, por lo que la operación clínica no puede depender de la nube.

---

## 4. Objetivos y Alcance

### 4.1. Objetivo general
Desarrollar e implementar una plataforma web integral de gestión de triage asistido y alerta epidemiológica temprana para CAPS que optimice el flujo y la priorización de la atención médica mediante el Sistema Manchester y permita la detección precoz de brotes de enfermedades estacionales, correlacionando las consultas barriales con variables meteorológicas en la ciudad de Formosa.

### 4.2. Objetivos específicos e indicadores verificables
1. Diseñar e implementar un módulo de ingreso clínico asistido basado en el protocolo Manchester de 5 niveles que automatice la clasificación de riesgo en la sala de espera. *(Indicador: clasificación determinística 0–240 min, recálculo en vivo, 100 % de reglas críticas cubiertas y prevención atómica de doble triage activo en `ManchesterTriageCalculationTest` y `ActiveTriageUniquenessTest`).*
2. Construir un tablero médico reactivo para visualizar y llamar a los pacientes en tiempo real según su prioridad clínica. *(Indicador: ordenamiento MTS > FIFO con actualización instantánea vía WebSockets Reverb en `/consultas` y `/sala-de-espera` sin PII, SQL de cola en `0,248 ms` sobre 5.030 episodios y auditoría inmutable por Eloquent + trigger PostgreSQL).*
3. Modelar una base de datos relacional y geoespacial en PostgreSQL/PostGIS que garantice integridad referencial y eficiencia en las consultas por barrio. *(Indicador: 18 tablas y 41 índices —incluidos GIST sobre 113 barrios y 17 CAPS—, integridad referencial `CASCADE`/`RESTRICT`/`SET NULL` y `ST_Contains` en `1,327 ms`, `-94,5 %` CPU vs recorrido secuencial).*
4. Desarrollar un motor analítico en Python con Scikit-Learn que consuma Open-Meteo y detecte anomalías en las consultas por síndrome febril y afecciones respiratorias. *(Indicador: ingesta diaria con caché de 7 días, 18 variables rezagadas 7–14 días sin *data leakage*, inferencia `< 200 ms` y *recall* `89,72 %` en riesgo alto con `0` brotes en riesgo bajo).*
5. Implementar mapas interactivos en Leaflet.js que representen mediante coropletas y mapas de calor las zonas de riesgo de Formosa Capital. *(Indicador: GeoJSON PostGIS de 113 barrios y 17 CAPS reales, caché `localStorage` offline, capa heatmap febril y 60 fps sin fugas validados en 32 pruebas JS).*
6. Aplicar principios de privacidad por diseño (Ley N° 25.326) y prácticas de *Green Software*. *(Indicador: 18 controles de privacidad verificados, cierre técnico completo `H-01`–`H-13` con 2FA TOTP obligatorio y telemetría de catálogo cerrado, `0` avisos `composer audit`, `158,5 MiB` en desarrollo / `~487 MiB` para 9 contenedores en producción y `SCI ≈ 1,04 gCO₂eq/episodio`).*

### 4.3. Alcance

**Incluye:**
- Autenticación con **5 roles**: admisión, enfermería de triage, médico de guardia, dirección del CAPS y **administrador del sistema** (`/personal` con alta, edición de rol, restablecimiento y baja lógica), **2FA TOTP RFC 6238 obligatorio en los 5 roles** con QR offline, cambio forzado de contraseña inicial, recuperación SMTP y cierre definitivo de registro público (`/register` → `404`) y autoeliminación (`/perfil` → `404`).
- Admisión con padrón local, aviso informativo art. 6 Ley N.º 25.326, selector de barrios georreferenciado y prevención atómica de ingresos duplicados.
- Clasificación MTS por signos vitales y discriminadores, ticket anonimizado imprimible (iniciales + `***DNI`) y posición estimada en la cola.
- Pantalla pública **`/sala-de-espera`** para monitor sin inicio de sesión ni PII y aviso sonoro offline (Web Audio API), sincronizada junto a `/triage`, `/consultas` y `/inicio` mediante WebSockets **Laravel Reverb**.
- Re-evaluación y *Clinical Override* con justificación inmediata o diferida, auditados de forma inmutable en Eloquent y mediante trigger PostgreSQL.
- Cola médica en tiempo real con estados (en espera, llamado, en consulta, completado, cancelado) y consultorio con cierre por diagnóstico presuntivo.
- Ingesta diaria de Open-Meteo con contingencia local de 7 días y parámetros epidemiológicos configurables.
- Telemetría disociada (catálogo cerrado sin texto libre, fecha diaria y temperatura a `0,5 °C`) mediante *Outbox* con depuración automática hacia un Hub FastAPI aislado.
- Modelo *Random Forest* de 3 clases servido por API y sincronización del riesgo hacia el nodo local.
- Panel de alertas, ranking, detalle de barrio y mapa coroplético y de calor con los **113 barrios** y **17 CAPS reales**.
- Endurecimiento OWASP (`0` avisos `composer audit`), auditoría completa de la Ley N° 25.326, informe de *Green Software*, manual operativo, portal `Centinela Docs` y despliegue productivo HTTPS en VPS con Caddy, Cloudflare y backups cifrados AES-256.

**Queda fuera:**
- Historia clínica electrónica completa e interoperabilidad con sistemas provinciales o nacionales (por ejemplo, SISA).
- Turnos programados.
- Reportes estadísticos exportables en PDF/CSV (RF10).
- Un tablero ministerial multi-CAPS independiente del nodo local.
- La validación del modelo con datos epidemiológicos reales y los trámites organizativos propios de la autoridad sanitaria (`H-08` y `H-09`: inscripción AAIP, política formal de 10 años y circuito ARCO).

### 4.4. Relación con el problema
Los objetivos 1 y 2 atacan directamente la desorganización de la sala de espera. Los objetivos 4 y 5 atacan la detección tardía de brotes. El objetivo 3 sostiene ambos con una base de datos eficiente y geoespacial, y el objetivo 6 hace viable el proyecto dentro del marco legal y de recursos de un efector público.

---

## 5. Marco Teórico / Estado del Arte

### 5.1. Sistema Manchester de Triage
El Sistema Manchester de Triage (MTS) es un método estandarizado de priorización clínica que asigna a cada paciente uno de cinco niveles de urgencia con un tiempo máximo de espera: rojo (inmediato), naranja (10 minutos), amarillo (60), verde (120) y azul (240). La decisión se apoya en **discriminadores**, que son hallazgos clínicos como vía aérea comprometida, dolor severo o signos de shock, y en los signos vitales (Mackway-Jones et al., 2014). Su carácter algorítmico lo vuelve apto para implementarse como un **Sistema de Soporte a la Decisión Clínica (CDSS)**; no obstante, la literatura en informática médica advierte que las reglas automáticas deben orientar al profesional sin reemplazar su juicio clínico ante hallazgos contextuales no capturados por los signos vitales, por lo que los sistemas de triage incorporan el mecanismo auditable de *Clinical Override* (Shortliffe & Sepúlveda, 2018; Ley N° 26.529, 2009).

### 5.2. Dengue, clima y vigilancia epidemiológica
El dengue es una arbovirosis transmitida principalmente por *Aedes aegypti*. Las lluvias generan criaderos y las temperaturas elevadas (óptimas entre 25 °C y 32 °C) junto con la humedad relativa aceleran el ciclo biológico del vector y del virus, produciendo un **desfase temporal** entre las precipitaciones y el incremento de casos clínicos (World Health Organization [WHO], 2009; Colón-González et al., 2013). En el proyecto, ese desfase se modeló como una ventana configurable de 7 a 14 días alimentada con registros meteorológicos diarios obtenidos mediante la API abierta de Open-Meteo (Open-Meteo, 2024). La vigilancia sindrómica, que cuenta casos de síndrome febril inespecífico, sospecha de dengue e infección respiratoria aguda antes de la confirmación de laboratorio, permite anticipar la intervención.

### 5.3. Computación en el borde y patrón Outbox
La **computación en el borde** (*edge computing*) procesa los datos cerca de donde se generan, reduciendo la latencia, la dependencia de red y la exposición de datos personales (Shi et al., 2016). En Centinela, cada CAPS es un nodo de borde autónomo y el análisis agregado ocurre en un Hub central. Para garantizar entrega confiable hacia el Hub ante cortes de conectividad sin acoplamiento síncrono se aplica el **patrón Transactional Outbox** con claves de idempotencia: el evento se persiste en la misma transacción que le da origen y un proceso desacoplado lo reintenta con retroceso exponencial (Richardson, 2018; Kleppmann, 2017).

### 5.4. Aprendizaje automático con Random Forest
Un *Random Forest* es un conjunto de árboles de decisión entrenados sobre submuestras de los datos y de las variables, cuyas predicciones se combinan por votación (Breiman, 2001). Es robusto frente al sobreajuste, maneja relaciones no lineales y permite interpretar la importancia de las variables, lo que lo hace adecuado para series epidemiológicas tabulares (Pedregosa et al., 2011; Géron, 2022). Para evitar fuga de datos futuros (*data leakage*) en series temporales epidemiológicas, la evaluación exige particiones estrictamente cronológicas y validación cruzada expansiva hacia adelante en lugar de muestreo aleatorio (Hyndman & Athanasopoulos, 2021).

### 5.5. Información geoespacial
PostGIS extiende PostgreSQL con tipos y funciones espaciales, como `ST_Contains`, `ST_AsGeoJSON` e índices GIST, permitiendo asociar cada paciente y efector sanitario a su barrio y servir polígonos y puntos en formato GeoJSON (Obe & Hsu, 2021). Leaflet.js (2024), sobre la cartografía libre de OpenStreetMap, representa esos polígonos como coropletas y mapas de calor en el navegador.

### 5.6. Protección de datos, seguridad y privacidad por diseño
La Ley N° 25.326 (2000) clasifica los datos de salud como **sensibles** (art. 2), exige medidas de seguridad y confidencialidad (arts. 9 y 10) y permite ceder información sin consentimiento cuando se aplica un **procedimiento de disociación** que impide identificar a los titulares (art. 11, inc. 3 e). Complementariamente, la Resolución 47/2018 de la Agencia de Acceso a la Información Pública establece medidas técnicas y organizativas recomendadas para el control de acceso, doble factor, registro de actividad, copias de respaldo cifradas y conservación (Agencia de Acceso a la Información Pública [AAIP], 2018), mientras que la Ley N° 26.529 (2009) consagra la confidencialidad e inviolabilidad de la historia clínica. El enfoque de **privacidad por diseño** propone siete principios fundacionales embebidos desde la arquitectura (Cavoukian, 2009), articulados en el ciclo de desarrollo con los riesgos de referencia OWASP Top 10 (OWASP Foundation, 2021; Hernández Bejarano, 2020).

### 5.7. Software sustentable
La ingeniería de software verde busca reducir las emisiones asociadas al cómputo. La especificación *Software Carbon Intensity* (SCI) de la Green Software Foundation, estandarizada como ISO/IEC 21031, mide las emisiones por unidad funcional (Green Software Foundation, 2023).

### 5.8. Antecedentes y trabajos similares
- **Sistemas clínicos y de triage en el ámbito local:** existen implementaciones del MTS dentro de suites hospitalarias comerciales orientadas a efectores de alta complejidad con conectividad permanente. A nivel provincial, el relevamiento en el CAPS "Dr. Luis María Codda" confirmó el uso de **SIGHO 4.0** como sistema virtual de historia clínica conectado a la red sanitaria provincial; sin embargo, no provee triage algorítmico en tiempo real, monitor de sala de espera ni operación *offline*, lo que obliga a sostener planillas de papel paralelas y transcripción posterior ante cortes de red o energía, además de registrar manualmente en cuadernos de novedades las derivaciones al **SIPEC** (Sistema Integrado Provincial de Emergencias y Catástrofes).
- **Vigilancia epidemiológica nacional:** en Argentina, la notificación de eventos de vigilancia obligatoria —como el Síndrome Febril Inespecífico (SFI) y las arbovirosis— se canaliza mediante el **Sistema Nacional de Vigilancia de la Salud (SNVS 2.0)** dentro del Sistema Integrado de Información Sanitaria Argentino (SISA), regulado por el Manual de Normas y Procedimientos de Vigilancia y Control de Eventos de Notificación Obligatoria (Ministerio de Salud de la Nación, 2022). Su enfoque es fundamentalmente notificatorio y retrospectivo sobre casos ya cargados, sin correlación climática predictiva en el punto de atención.
- **Aporte diferencial de Centinela:** une en un mismo flujo la priorización clínica en el primer nivel de atención y la vigilancia sindrómica barrial anticipada por clima, con una arquitectura que funciona sin conexión y no expone datos identificatorios.

---

## 6. Metodología y Planificación

### 6.1. Estrategia metodológica
Se adoptó un enfoque **ágil e iterativo** de 8 sprints semanales —apoyado en los principios de ingeniería de requerimientos, diseño modular y aseguramiento de la calidad propuestos por Pressman (2010) y Sommerville (2011)—, con un tablero Kanban en Jira Software (tablero general y tableros por integrante) y control de versiones en GitHub con un flujo *GitFlow* simplificado: `main` para entregas, `develop` para integración y una rama por historia de usuario. Sobre esa base se sumaron cuatro prácticas:

1. **Desarrollo guiado por especificaciones y contratos.** Antes de paralelizar los Sprints 4 a 7, el equipo congeló un documento de contratos (`docs/specs/00_contracts.md`) con los estados clínicos, el evento de dominio `ConsultationCompleted`, el esquema compartido de base de datos y los contratos JSON entre el nodo y el Hub. Esto permitió que los tres integrantes trabajaran en paralelo sin bloquearse.
2. **Desarrollo guiado por pruebas (TDD).** Cada cambio de lógica se acompañó de su prueba automatizada (Beck, 2003), con integración continua en GitHub Actions: estilo con Laravel Pint, *build* de assets, pruebas JS y PHPUnit sobre PostgreSQL/PostGIS.
3. **Trazabilidad con Jira.** Cada rama, *commit* y *Pull Request* lleva solo las claves de su historia de usuario, verificadas por un control automático (`jira-key-guard`). Toda integración a `develop` se hizo por *Pull Request* con revisión humana y una autoauditoría previa.
4. **Seguridad y validación de campo integradas al ciclo ágil.** Siguiendo el enfoque de ciclo de vida de desarrollo ágil de software seguro (Hernández Bejarano, 2020), las verificaciones de autorización RBAC, cabeceras OWASP y disociación de datos se integraron directamente en la suite de CI, mientras que en el Sprint 1 se validaron los requerimientos contra la operación real del CAPS "Dr. Luis María Codda".

### 6.2. Cronograma
| Sprint | Fechas planificadas | Contenido |
| :---: | :--- | :--- |
| 1 | 13/10 – 19/10/2026 | Relevamiento, requerimientos, MTS, arquitectura, prototipos y GeoJSON |
| 2 | 20/10 – 26/10/2026 | Repositorio, Laravel, PostgreSQL/PostGIS, modelo de datos y autenticación con roles |
| 3 | 27/10 – 02/11/2026 | Admisión, algoritmo MTS, ticket, *Clinical Override* y auditoría |
| 4 | 03/11 – 09/11/2026 | Cola médica en tiempo real, consultorio y cierre por diagnóstico |
| 5 | 10/11 – 16/11/2026 | Open-Meteo, configuración epidemiológica, anonimización y Hub FastAPI |
| 6 | 17/11 – 23/11/2026 | Pipeline de datos, desfase lluvia-casos, Random Forest e inferencia |
| 7 | 24/11 – 30/11/2026 | Mapa Leaflet, API geoespacial, detalle de barrio y rendimiento |
| 8 | 01/12 – 08/12/2026 | QA integral, OWASP, Green Software, manual, informe y demo |

El plan de trabajo original incluye los diagramas de Gantt y PERT, con camino crítico S1 → S2 → S3 → S4 → S6 → S7 → S8 (ver Anexo A).

**Desvíos respecto de la planificación:**
- En el Sprint 4 se incorporó un bloque de correcciones de entrada de 21 puntos de historia, surgido de la validación manual del triage.
- La ejecución real comprimió los Sprints 5 a 7 en días consecutivos, gracias al trabajo en paralelo sobre contratos congelados.

El seguimiento consolidado en el tablero Kanban de Jira cerró los 8 sprints con el **100 % de los puntos de historia completados (266 / 266 SP)**, ampliados posteriormente con el bloque de hardening pre-defensa (**PRs `#36`–`#40`**), el despliegue productivo en VPS y el portal versionado **`Centinela Docs`** (`v1.1.0`):

| Integrante | Puntos de historia (SP) | Estado en Jira | Pull Requests principales |
| :--- | :---: | :---: | :--- |
| Budiño, Valeria | 90 / 90 (100 %) | Cerrado | PRs #21, #27, #30, #32 (y entregas S1–S3) |
| González, Enrique Maximiliano | 82 / 82 (100 %) | Cerrado | PRs #25, #26, #28, #29, #31 (y entregas S1–S3) |
| Pineda, Antonio Gabriel | 94 / 94 (100 %) | Cerrado | PRs #16–#20, #22–#24, #33–#40 (cierre S1–S8, pre-defensa y VPS) |
| **Total del proyecto** | **266 / 266 (100 %)** | **8 / 8 sprints cerrados** | **23 PRs integradas con CI en verde (`v1.0.0` → `v1.1.0`)** |

### 6.3. Roles del equipo
| Integrante | Rol principal | Módulos a cargo |
| :--- | :--- | :--- |
| Budiño, Valeria | Frontend, UX/UI y entregables | Admisión reactiva, ticket, *Clinical Override*, cola médica, consultorio, configuración epidemiológica, alertas y detalle de barrio, auditoría de datos personales, manual e informe |
| González, Enrique Maximiliano | Backend, arquitectura de datos y APIs | PostgreSQL/PostGIS, modelo de datos y auditoría, algoritmo MTS, Open-Meteo, API de inferencia, sincronización de riesgo, API geoespacial, OWASP y Green Software |
| Pineda, Antonio Gabriel | Full Stack, analítica geoespacial, QA y DevOps | Repositorio y CI, pruebas de integración, telemetría Outbox y anonimización, pipeline ML Random Forest, visor Leaflet + 17 CAPS, 2FA/Reverb/`/personal`/`/sala-de-espera`, despliegue VPS y defensa |

### 6.4. Tecnologías y recursos
| Capa | Tecnología |
| :--- | :--- |
| Nodo CAPS | PHP 8.5.12, Laravel 13.45, Livewire 4.4, Laravel Reverb 1.14, Alpine.js 3.4, Tailwind CSS 3 |
| Base de datos | PostgreSQL 18 + PostGIS 3.7 (18 tablas, 41 índices, triggers PL/pgSQL) |
| Hub analítico | Python 3.12, FastAPI, Pydantic, Pandas, Scikit-Learn (`rf-v1.0`) |
| Mapas y clima | Leaflet.js 1.9.4, Leaflet.heat, OpenStreetMap, API Open-Meteo |
| Infraestructura y borde | Docker Compose (9 contenedores prod), Caddy 2 (Let's Encrypt), Cloudflare DNS, SMTP (`smtps`), GitHub Actions |
| Gestión y versionado | Jira Software, OpenProject, GitHub (`v1.0.0` / `v1.1.0` Releases) y Google Drive |

Respecto del plan de trabajo, se actualizaron las versiones a las vigentes al cierre: Livewire 4 en lugar de 3, PostgreSQL 18 en lugar de 16 y Laravel Reverb para sincronización en tiempo real.

---

## 7. Desarrollo / Implementación

### 7.1. Arquitectura
```mermaid
flowchart LR
  subgraph CAPS["Nodo CAPS (Edge, offline-first + Reverb wss://)"]
    A[Admisión /personal] --> T[Triage MTS] --> Q[Cola médica] --> C[Consultorio]
    Q -. Reverb 0 PII .-> SR[/sala-de-espera pública/]
    C -- ConsultationCompleted --> AN[AnonymizerService catálogo cerrado]
    AN --> O[(outbox_telemetry_events)]
    DB[(PostgreSQL + PostGIS<br/>18 tablas · datos identificatorios)]
    D[Alertas + Mapa 113 barrios / 17 CAPS]
  end
  subgraph HUB["Hub analítico (FastAPI)"]
    I[POST /api/v1/telemetry<br/>Pydantic extra=forbid] --> H[(centinela_hub)]
    H --> M[Random Forest] --> R[GET /api/v1/neighborhoods/risks]
  end
  OM[Open-Meteo] --> CAPS
  O -- HTTPS + X-CAPS-Key<br/>solo datos disociados --> I
  R -- riesgo por barrio --> D
```
*Figura 1. Arquitectura Edge-to-Hub de Centinela (`v1.1.0`).*

- El **nodo CAPS** concentra toda la operación clínica, autenticación 2FA TOTP, gestión `/personal` y datos identificatorios; difunde únicamente eventos sin PII hacia `/sala-de-espera`, `/triage`, `/consultas` e `/inicio` mediante **Laravel Reverb**.
- El **Hub** tiene su propia base de datos (`centinela_hub`), con un rol de PostgreSQL al que se le revocó explícitamente el acceso a la base clínica.
- La comunicación entre ambos es exclusivamente HTTPS, autenticada con la cabecera `X-CAPS-Key`.
- En el **despliegue productivo verificado (`deploy/{caps,hub,proxy,scripts}`, documentado en `docs/deploy/vps_playbook.md`)**, 9 contenedores operan en redes Docker aisladas (`centinela_caps_internal` y `centinela_hub_internal`, sin puertos de BD al host) detrás de **Caddy 2** con certificados automáticos Let's Encrypt sobre una VPS **DonWeb Ubuntu 24.04.5 LTS** (`2 vCPU / 2 GB RAM + 3 GB swap`), DNS híbrido en **Cloudflare** (`https://caps.centinelafsa.site`, `https://hub.centinelafsa.site`, redirección 301 desde `@`/`www`), **Hostinger Mail** (`smtp.hostinger.com:465` `smtps`) y respaldos diarios cifrados AES-256-CBC PBKDF2 (`H-05`).

### 7.2. Modelado de datos
El esquema `centinela` integra **18 tablas** y **41 índices** con integridad referencial estricta (`RESTRICT`/`CASCADE`/`SET NULL`), destacando 10 entidades de dominio más 8 tablas auxiliares (`password_reset_tokens`, `sessions`, `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `migrations`):

- `users`: 5 roles (`admission`, `triage_nurse`, `doctor`, `director`, `admin`), baja lógica (`deactivated_at` indexado, `H-04`), cambio forzado inicial (`must_change_password`, `H-02`) y columnas 2FA TOTP cifradas (`two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`).
- `patients`: datos filiatorios, DNI único y borrado lógico (`softDeletes`).
- `neighborhoods`: catálogo de **113 polígonos barriales oficiales** de Formosa Capital en SRID 4326 con índice espacial `GIST`, nivel, probabilidad y última sincronización de riesgo.
- `health_centers`: catálogo georreferenciado de **17 CAPS reales** de Formosa Capital con punto espacial `Point(4326)` e índice `GIST`.
- `triages`: signos vitales en `jsonb`, discriminadores, prioridad algorítmica/final, estado e **índice único parcial `uq_triages_one_active_per_patient`** (impide doble triage activo a nivel de BD).
- `triage_audit_logs`: reclasificaciones sin `updated_at`, `restrictOnDelete` sobre `triage_id` y **trigger PostgreSQL `trg_triage_audit_logs_immutable`** bloqueando `UPDATE`/`DELETE` (`H-11`).
- `consultations`: diagnóstico presuntivo del catálogo, notas, indicaciones y resultado.
- `weather_records`, `epidemiology_settings` y `outbox_telemetry_events` (con depuración automática `telemetry:prune-sent --days=30` de registros enviados).

El diagrama entidad-relación y el diccionario columna por columna residen en [`docs/database_dictionary.md`](../database_dictionary.md) (Anexo B).

### 7.3. Interfaces, seguridad operativa y tiempo real
**Autenticación 2FA y gestión de personal (`/personal`).** Las rutas de login y perfil fueron endurecidas eliminando `/register` (`H-01` → `404`) y `/perfil` (`H-04` → `404`), localizadas al 100 % en español (`/ingresar`, `/recuperar-contrasena`), con desbloqueo en vivo de límite `429` vía Reverb, cambio obligatorio inicial de clave y **2FA TOTP RFC 6238 obligatorio en los 5 roles** mediante QR SVG local offline. Desde `/personal`, el rol exclusivo `Administrador del Sistema` da de alta usuarios, asigna roles, reinicia claves o 2FA y aplica baja lógica preservando trazabilidad clínica.

**Admisión y triage.** Un único formulario (`/pacientes/nuevo`) muestra el aviso informativo del art. 6 (Ley N.º 25.326), registra o precarga al paciente por DNI y calcula su clasificación MTS en vivo. Al guardar, se bloquea atómicamente cualquier doble ingreso activo y se emite el **ticket anonimizado** (`TR-XXXXX`, iniciales y últimos 3 dígitos `***DNI`, `H-10`) con su posición estimada en espera.

![Formulario de admisión con clasificación en vivo](../manuals/img/04-admision-discriminadores.png)
*Figura 2. Discriminadores Manchester y clasificación sugerida.*

**Clinical Override.** Enfermería y medicina pueden reclasificar con un clic y justificar en el momento o de forma diferida en emergencias. La inmutabilidad queda garantizada en Eloquent (`ImmutableModelException`) y en PostgreSQL (`trg_triage_audit_logs_immutable`).

![Reclasificación con justificación clínica](../manuals/img/09-override-modal.png)
*Figura 3. Ventana de reclasificación auditada.*

**Cola médica, sala de espera pública y consultorio.** `/consultas`, `/triage` y la nueva pantalla pública **`/sala-de-espera`** (sin login ni consulta a `patients`, equipada con aviso sonoro offline Web Audio API) se actualizan al instante por **WebSockets Laravel Reverb** con respaldo silencioso *Offline-First*. El consultorio exige un diagnóstico presuntivo del catálogo estandarizado (siete diagnósticos, tres febriles bajo vigilancia) para cerrar la atención con alta o derivación SIPEC.

![Cola de atención médica](../manuals/img/12-cola-llamado.png)
*Figura 4. Cola médica con paciente llamado a consultorio.*

**Telemetría disociada y catálogo cerrado (`H-06`, `H-07`).** Al cerrarse la consulta, `ConsultationCompleted` dispara `AnonymizerService`. El servicio ignora por completo el texto libre de síntomas y construye una **lista blanca** estricta: barrio, grupo etario, prioridad MTS, diagnóstico, códigos cerrados de síntomas (`ALLOWED_SYMPTOM_CODES`), temperatura redondeada a `0,5 °C` y fecha truncada a día (`00:00:00`). El Hub FastAPI valida el contrato con Pydantic `extra="forbid"` (HTTP `422` ante cualquier campo inesperado).

**Motor predictivo, mapa y 17 CAPS reales.** El *pipeline* agrupa la telemetría por semana epidemiológica y barrio con 18 variables rezagadas 7–14 días sin *data leakage* y sirve `RandomForestClassifier` (`rf-v1.0`) en `< 200 ms`. En `/inicio`, el visor Leaflet (`113` polígonos PostGIS con caché `localStorage` + capa de calor `leaflet.heat`) incorpora los marcadores georreferenciados de los **17 CAPS reales de Formosa Capital** destacando el nodo local con halo pulsante. Todo el entorno demostrativo opera 100 % offline con `DemoScenarioSeeder` y `docs/defense/demo_script.md`.

![Panel de alertas epidemiológicas](../manuals/img/19-dashboard-alertas.png)
*Figura 5. Alertas, métricas y ranking de barrios por riesgo.*

![Mapa coroplético de riesgo por barrio](../manuals/img/20-mapa-barrios.png)
*Figura 6. Mapa de Formosa Capital coloreado por nivel de riesgo.*

### 7.4. Código relevante y consultas SQL/PostGIS críticas
La obtención de conteos febriles por barrio, la posición estimada en espera (`Triage::estimatedQueuePosition`) y el cruce espacial (`ST_Contains`) resuelven en consultas parametrizadas $O(1)$ con índices compuestos y GIST:

```php
$counts = $this->closedConsultations(CarbonImmutable::now()->subDays(self::WINDOW_DAYS))
    ->groupBy('patients.neighborhood_id')
    ->select('patients.neighborhood_id')
    ->selectRaw('count(*) as total_7d')
    ->selectRaw('count(*) filter (where consultations.diagnosis in (?, ?, ?)) as febrile_7d', $febriles);

return DB::table('neighborhoods')
    ->leftJoinSub($counts, 'c', 'c.neighborhood_id', '=', 'neighborhoods.id');
```

Complementariamente, la re-evaluación concurrente utiliza bloqueo pesimista transaccional (`lockForUpdate()` bajo `DB::transaction`), el unicidad de ingreso activo queda reforzada por el índice parcial `uq_triages_one_active_per_patient` y la auditoría inmutable por el trigger `BEFORE UPDATE OR DELETE ON triage_audit_logs`. El código fuente completo y la documentación versionada se alojan en [https://github.com/Gabiota2806/centinela](https://github.com/Gabiota2806/centinela), junto con planificación y relevamiento de campo en [https://github.com/Gabiota2806/centinela-docs](https://github.com/Gabiota2806/centinela-docs).

---

## 8. Resultados y Pruebas

### 8.1. Resultados obtenidos y matriz de trazabilidad funcional
| Requerimiento | Estado | Evidencia principal y observación (`v1.1.0`) |
| :--- | :---: | :--- |
| RF01 Usuarios, RBAC y 2FA | Cumplido | **5 roles** (`UserRole`), gestión `/personal`, **2FA TOTP obligatorio** (`TotpService`), recuperación SMTP y cierre `/register` y `/perfil` (`404`) |
| RF02 Registro de pacientes | Cumplido | Padrón `/pacientes`, búsqueda por DNI y bloqueo atómico de ingresos duplicados (`uq_triages_one_active_per_patient`) |
| RF03 Triage MTS automatizado | Cumplido | 5 niveles por signos vitales y discriminadores, más ticket anonimizado (`TR-XXXXX`, iniciales + `***DNI`) |
| RF04 Cola médica y sala en vivo | Cumplido | Actualización en vivo por WebSockets Reverb (`caps.clinical-queue` / `caps.waiting-room`) y pantalla pública `/sala-de-espera` con 0 PII |
| RF05 Cierre con diagnóstico | Cumplido | Catálogo de 7 diagnósticos presuntivos, obligatorio, despachando `ConsultationCompleted` |
| RF06 Ingesta meteorológica | Cumplido | Cron diario `weather:fetch-daily` con contingencia local de 7 días |
| RF07 Motor predictivo | Cumplido con datos sintéticos | Pipeline `18` features rezagadas 7–14 días y `rf-v1.0` (`89,72 %` recall en `high`, ver 8.3) |
| RF08 Mapa geoespacial | Cumplido | Coropletas, heatmap, detalle barrial y marcadores sobre **113 barrios oficiales** y **17 CAPS reales** |
| RF09 Alertas sanitarias | Cumplido | Avisos de riesgo alto, umbral febril, lluvia e indicador `HubConnectionStatus` |
| RF10 Reportes y exportación | Parcial | Métricas en pantalla y modal por barrio, sin exportación PDF/CSV |
| RF11 Clinical Override auditado | Cumplido | Bitácora inmutable en Eloquent (`ImmutableModelException`) y PostgreSQL (`restrictOnDelete` + trigger `trg_triage_audit_logs_immutable`) |
| RF12 Telemetría asíncrona offline | Cumplido | Outbox con catálogo cerrado de síntomas (`H-06`), fecha diaria/temp. `0,5 °C` (`H-07`) y depuración automática `telemetry:prune-sent` |
| RNF01 Ley N° 25.326 | Cumplido técnico | **18 controles (`C-01`–`C-18`)** y cierre técnico completo `H-01`–`H-13`; solo restan trámites organizativos AAIP/ARCO/10 años (ver 8.4) |
| RNF02 Responsive | Cumplido | Verificado en escritorio, tablet (`768 px`) y modo televisor (`/sala-de-espera`) |
| RNF03 Rendimiento < 1,5 s | Cumplido | Pantallas en `57,7–207,7 ms` ($O(1)$), inferencia ML `< 200 ms`, `ST_Contains` en `1,33 ms` y 60 fps en Leaflet |
| RNF04 Green Software | Cumplido | `158,5 MiB` RAM en desarrollo (`~487 MiB` en producción para 9 contenedores), `SCI ≈ 1,04 gCO₂eq/episodio` y presupuesto SQL $O(1)$ (Anexo D) |
| RNF05 Seguridad OWASP | Cumplido | 10 categorías evaluadas (`86` tests / `673` aserciones), CSP con `wss://`, rate limiting dual y **`0` avisos en `composer audit`** (`Laravel 13.45.0`) |
| RNF06 Offline-first | Cumplido | Admisión, 2FA TOTP, triage, cola, `/sala-de-espera` y consultorio 100 % independientes de Internet |

### 8.2. Estrategias de prueba, validación y usabilidad
- **Pruebas automatizadas (`759` pruebas en verde al cierre `v1.1.0`, `0` fallos):**
  - **69 archivos de PHPUnit 12 con 670 pruebas (`4.349` aserciones):** pruebas unitarias, integración PostGIS, Livewire, RBAC de 5 roles, **2FA TOTP** (`TwoFactorAuthenticationTest`, `TotpServiceTest`), gestión `/personal` (`StaffManagementTest`), sala de espera sin PII (`WaitingRoomDisplayTest`), WebSockets Reverb (`WebSocketBroadcastTest`, `RateLimitWebSocketTest`), unicidad atómica (`ActiveTriageUniquenessTest`), capa CAPS (`HealthCentersApiTest`), cumplimiento normativo (`PersonalDataProtectionTest`), hardening (`OwaspHardeningTest`, `SecurityHeadersMiddlewareTest`), presupuesto SQL (`QueryEfficiencyBudgetTest`) y suite E2E (`FullSystemE2ETest`).
  - **Estándar PHP Laravel Pint:** **199 archivos PASS** (`0` incidencias).
  - **57 pruebas de `pytest` en el Hub (6 archivos):** contratos, rechazo HTTP `422` de PII, ausencia de *data leakage*, unificación de *routers* y latencia de inferencia.
  - **32 pruebas de Node (`node --test`, 6 archivos):** visor Leaflet, marcadores de CAPS (`health-centers.test.js`), WebSockets (`centinela-ws.test.js`), sanitización XSS, caché offline, 60 fps y ausencia de fugas de memoria.
- **Integración continua y despliegue verificado:** cada *Pull Request* ejecuta Pint, Vite, pruebas JS y PHPUnit sobre PostgreSQL/PostGIS; adicionalmente se validó en vivo la réplica productiva en VPS DonWeb (`https://caps.centinelafsa.site` y `https://hub.centinelafsa.site/health`) con Caddy HTTPS Let's Encrypt, backups cifrados AES-256-CBC y envío SMTP TLS.
- **Validación de campo, QA manual y declaración formal de usabilidad:** los flujos iniciales se validaron contra la entrevista del `21/10/2026` en el CAPS "Dr. Luis María Codda" (`Analisis_Entrevista_CAPS_Codda.md`), complementada con QA manual en escritorio/tablet y ensayo en 5 actos (`demo_script.md`). Por ausencia de convenio institucional y alcance académico del TIF, **no se ejecutaron aún pruebas formales de usabilidad (SUS / heurísticas) ni aceptación clínica con usuarios finales reales**, quedando establecidas como prioridad inmediata previa a un piloto sanitario.
- **Rendimiento, seguridad y sustentabilidad:** inferencia ML en `< 200 ms`, pantallas del nodo en `57,7`–`207,7 ms` ($O(1)$), consulta espacial `ST_Contains` con índice GIST en `1,33 ms` vs `24,34 ms` (`18,3×` más rápida), cola médica en `0,25 ms`, **`0` avisos en `composer audit`**, consumo basal de **`158,5 MiB` RAM** en desarrollo (`~487 MiB` en producción para los 9 contenedores en VPS de 2 GB) y **`SCI ≈ 1,04 gCO₂eq/episodio`** (`-89 %` frente al circuito en papel A4, Anexo D).

### 8.3. Evaluación del modelo predictivo (`rf-v1.0`)
El modelo se evaluó sobre un **año completo no visto** (`N = 1.224` semanas-barrio, diciembre de 2025 a noviembre de 2026) respecto del entrenamiento (`2.472` semanas-barrio) de la serie sintética calibrada de Formosa Capital:

| Clase Real \ Predicha | Pred. `low` | Pred. `moderate` | Pred. `high` | Soporte | Precisión | Recall | F1-Score |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **`low` (0)** | **411** *(70,1 %)* | 161 *(27,5 %)* | 14 *(2,4 %)* | 586 | 0,8562 | 0,7014 | 0,7711 |
| **`moderate` (1)** | 69 *(24,8 %)* | **140** *(50,4 %)* | 69 *(24,8 %)* | 278 | 0,4142 | 0,5036 | 0,4545 |
| **`high` (2)** | **0** *(0,0 %)* | 37 *(10,3 %)* | **323** *(89,7 %)* | 360 | 0,7956 | **0,8972** | 0,8433 |

- **Métricas globales:** Exactitud (*Accuracy*) = **`71,41 %`** · Macro-F1 = **`0,6897`** (validación cruzada temporal: `0,6812`) · Weighted-F1 = **`0,7205`**.
- **Análisis de sensibilidad:** mediante `class_weight="balanced"`, **ninguna semana de brote real (`high`) fue subestimada como riesgo bajo (`0` falsos negativos extremos)**, priorizando alertas tempranas sujetas a verificación directiva; las variables climáticas rezagadas 7–14 días (`vector_suitability_lag_7_14d`, `humidity_mean_lag_7d`, `temp_mean_lag_14d`, `temp_mean_lag_7d`) explicaron más del 62 % de la importancia del modelo.

### 8.4. Cumplimiento de la protección de datos (`Ley N° 25.326`)
La auditoría técnica contrastada frente a la Ley N.º 25.326, la Ley N.º 26.529 y la Resolución AAIP 47/2018 verificó **18 controles (`C-01`–`C-18`)** con pruebas en CI y dio cierre a los **13 hallazgos registrados (`H-01`–`H-13`, Anexo C)**:

- **Hallazgos técnicos resueltos (`100 %` cerrados en software/despliegue):** eliminación de registro público (`/register` → `404`, `H-01`) y autoeliminación de perfil (`/perfil` → `404`, `H-04`), contraseñas iniciales seguras y cambio forzado (`H-02`), HTTPS/TLS en Caddy + cookies seguras (`H-03`), backups cifrados AES-256-CBC PBKDF2 (`H-05`), catálogo cerrado de síntomas sin texto libre (`H-06`), truncado diario de fecha y redondeo térmico a `0,5 °C` (`H-07`), ticket impreso con iniciales y `***DNI` (`H-10`), `restrictOnDelete` + trigger PostgreSQL inmutable (`H-11`), cabeceras OWASP (`H-12`), depuración programada de Outbox enviado (`H-08` técnico), aviso art. 6 en admisión (`H-09` técnico) y sesión de 8 horas compensada con 2FA TOTP obligatorio en los 5 roles (`H-13`).
- **Pendientes organizativos exclusivos de la autoridad sanitaria (previos a operación clínica real):**
  - inscripción formal de la base clínica ante la AAIP (art. 21) y exhibición física de cartelera informativa en el CAPS (`H-09`);
  - aprobación institucional de la política de retención mínima de 10 años (Ley N.º 26.529) y designación del circuito administrativo de atención de derechos ARCO (`H-08`).

### 8.5. Evaluación frente a los objetivos
- **Objetivos 1 a 3, 5 y dimensión técnica del 6:** cumplidos al 100 % y verificados tanto en entorno local Docker como en despliegue productivo HTTPS (`centinelafsa.site`).
- **Objetivo 4:** cumplido en su dimensión técnica (*pipeline*, `Random Forest` e inferencia `< 200 ms`), con la salvedad explícita de haberse validado sobre datos sintéticos calibrados de Formosa Capital.
- **Restante del Objetivo 6:** solo restan las gestiones administrativas propias de la autoridad sanitaria responsable de la base de datos.

### 8.6. Limitaciones encontradas
- **Datos reales:** la ausencia de convenio y series clínicas históricas del efector impide medir el desempeño epidemiológico real del modelo y exige recalibración previa a un piloto sanitario.
- **Integración y despliegue:** al unificar ramas paralelas surgieron desajustes de configuración entre cliente Hub, empaquetado Python (`backend_analytics`) y puertos SSH de infraestructura (`5681` en VPS Ubuntu 24.04), resueltos y blindados mediante `DeployProductionReadinessTest` y fixes en `bootstrap-ubuntu.sh` / `deploy/hub/`.
- **Alcance funcional remanente:** la exportación de reportes estadísticos (RF10) y las pruebas formales de usabilidad (SUS) con personal real de CAPS quedan fuera de la ventana de este TIF.

---

## 9. Conclusiones y Trabajos Futuros

### 9.1. Reflexiones
Centinela demuestra que es posible ordenar la atención del primer nivel por gravedad clínica y, con los mismos registros, alimentar una vigilancia epidemiológica anticipada, sin que la identidad de los pacientes salga del centro de salud. La arquitectura *Edge-to-Hub* resultó la decisión central del proyecto: resolvió a la vez la resiliencia frente a cortes de conectividad y la restricción legal sobre datos sensibles.

En lo metodológico, congelar los contratos antes de paralelizar permitió que tres personas desarrollaran módulos interdependientes al mismo tiempo. El desarrollo guiado por pruebas, junto con la integración continua, dio la confianza necesaria para evolucionar el sistema tras la evaluación inicial —sumando 2FA obligatorio, gestión `/personal`, sala de espera en tiempo real sin PII, 17 CAPS y despliegue productivo HTTPS— sin introducir regresiones. A la vez, la experiencia mostró que las pruebas automatizadas no reemplazan la validación manual ni el relevamiento directo en terreno.

Desde la experiencia del equipo, construir Centinela implicó dar el salto desde proyectos académicos acotados hacia un sistema distribuido con restricciones reales de salud pública, privacidad legal y conectividad intermitente. El relevamiento en el CAPS "Dr. Luis María Codda" nos obligó a contrastar nuestras suposiciones iniciales con la rutina concreta de la enfermería de guardia, redefiniendo flujos clave como la unificación de admisión y triage o el *Clinical Override* con justificación diferida. La mayor dificultad estuvo en coordinar líneas de desarrollo en paralelo sobre tecnologías distintas (Laravel/Livewire/Reverb, PostGIS, FastAPI/Scikit-Learn, Leaflet y Docker/Caddy) manteniendo trazabilidad; superarla exigió disciplina en contratos escritos, revisión cruzada de cada *Pull Request* y respeto estricto por las pruebas automatizadas. Ese aprendizaje colaborativo constituyó el principal valor formativo del proyecto.

### 9.2. Aportes realizados
- Una herramienta de código abierto, sin costos de licencia, desplegable tanto on-premise en un CAPS como en VPS cloud de bajos recursos (`2 GB` RAM + swap).
- Un circuito completo de triage estandarizado, sala pública sin PII y auditoría médico-legal inmutable en aplicación y base de datos.
- Un modelo de integración entre atención primaria y vigilancia epidemiológica que cierra técnicamente la Ley N.º 25.326 y el estándar OWASP Top 10 desde la arquitectura.
- Documentación versionada (`Centinela Docs`): contratos técnicos, auditorías de cumplimiento/seguridad/sustentabilidad, diccionario de datos, manual ilustrado, playbook VPS y este informe.

### 9.3. Posibles mejoras y continuidad
1. **Validación con datos reales:** recalibrar el modelo predictivo con series epidemiológicas oficiales mediante convenio con la autoridad sanitaria provincial.
2. **Formalización institucional (`H-08` / `H-09`):** completar la inscripción ante la AAIP, política formal de retención de 10 años y circuito administrativo ARCO.
3. **Reportes y multi-CAPS:** exportación de reportes estadísticos (RF10) en PDF/CSV y tablero ministerial central multi-efector en el Hub.
4. **Interoperabilidad sanitaria:** integración con los sistemas nacionales de vigilancia (SNVS 2.0 / SISA) y con la historia clínica electrónica provincial (SIGHO 4.0).
5. **Usabilidad con personal real:** ejecutar pruebas formales de usabilidad (SUS / heurísticas) y medición de tiempos de espera junto al personal del CAPS.

---

## 10. Bibliografía

Agencia de Acceso a la Información Pública. (2018). *Resolución 47/2018: Medidas de seguridad recomendadas para el tratamiento y conservación de los datos personales*. Boletín Oficial de la República Argentina. https://www.argentina.gob.ar/normativa/nacional/resoluci%C3%B3n-47-2018-312662

Beck, K. (2003). *Test-driven development: By example*. Addison-Wesley.

Breiman, L. (2001). Random forests. *Machine Learning, 45*(1), 5–32. https://doi.org/10.1023/A:1010933404324

Cavoukian, A. (2009). *Privacy by design: The 7 foundational principles*. Information and Privacy Commissioner of Ontario.

Colón-González, F. J., Fezzi, C., Lake, I. R., & Hunter, P. R. (2013). The effects of weather and climate change on dengue. *PLOS Neglected Tropical Diseases, 7*(11), e2503. https://doi.org/10.1371/journal.pntd.0002503

Géron, A. (2022). *Hands-on machine learning with Scikit-Learn, Keras, and TensorFlow* (3rd ed.). O'Reilly Media.

Green Software Foundation. (2023). *Software Carbon Intensity (SCI) specification* (ISO/IEC 21031). https://greensoftware.foundation/

Hernández Bejarano, M. (2020). *Ciclo de vida de desarrollo ágil de software seguro*. Fundación Universitaria Los Libertadores. https://elibro.net/es/lc/unne/titulos/197008

Hyndman, R. J., & Athanasopoulos, G. (2021). *Forecasting: Principles and practice* (3rd ed.). OTexts. https://otexts.com/fpp3/

Kleppmann, M. (2017). *Designing data-intensive applications: The big ideas behind reliable, scalable, and maintainable systems*. O'Reilly Media.

Laravel. (2026). *Laravel documentation (v13.x)*. https://laravel.com/docs

Leaflet. (2024). *Leaflet: An open-source JavaScript library for mobile-friendly interactive maps*. https://leafletjs.com/reference.html

Ley N° 25.326. (2000). *Protección de los datos personales*. Boletín Oficial de la República Argentina.

Ley N° 26.529. (2009). *Derechos del paciente en su relación con los profesionales e instituciones de la salud*. Boletín Oficial de la República Argentina.

Mackway-Jones, K., Marsden, J., & Windle, J. (Eds.). (2014). *Emergency triage: Manchester Triage Group* (3rd ed.). BMJ Books; Wiley-Blackwell.

Ministerio de Salud de la Nación. (2022). *Manual de normas y procedimientos de vigilancia y control de eventos de notificación obligatoria: Actualización 2022*. Dirección de Epidemiología, República Argentina. https://www.argentina.gob.ar/salud/epidemiologia

Obe, R. O., & Hsu, L. S. (2021). *PostGIS in action* (3rd ed.). Manning Publications.

Open-Meteo. (2024). *Weather API documentation*. https://open-meteo.com/en/docs

OWASP Foundation. (2021). *OWASP Top 10: The ten most critical web application security risks*. https://owasp.org/Top10/

Pedregosa, F., Varoquaux, G., Gramfort, A., Michel, V., Thirion, B., Grisel, O., Blondel, M., Prettenhofer, P., Weiss, R., Dubourg, V., Vanderplas, J., Passos, A., Cournapeau, D., Brucher, M., Perrot, M., & Duchesnay, É. (2011). Scikit-learn: Machine learning in Python. *Journal of Machine Learning Research, 12*, 2825–2830.

PostgreSQL Global Development Group & PostGIS Development Group. (2026). *PostgreSQL 18 & PostGIS 3.7 documentation*. https://www.postgresql.org/docs/18/index.html

Pressman, R. S. (2010). *Ingeniería del software: Un enfoque práctico* (7.ª ed.). McGraw-Hill.

Richardson, C. (2018). *Microservices patterns: With examples in Java*. Manning Publications.

Shi, W., Cao, J., Zhang, Q., Li, Y., & Xu, L. (2016). Edge computing: Vision and challenges. *IEEE Internet of Things Journal, 3*(5), 637–646. https://doi.org/10.1109/JIOT.2016.2579198

Shortliffe, E. H., & Sepúlveda, M. J. (2018). Clinical decision support in the era of artificial intelligence. *JAMA, 320*(21), 2199–2200. https://doi.org/10.1001/jama.2018.17163

Sommerville, I. (2011). *Ingeniería de software* (9.ª ed.). Pearson Educación.

World Health Organization. (2009). *Dengue: Guidelines for diagnosis, treatment, prevention and control*. https://apps.who.int/iris/handle/10665/44188

---

## 11. Anexos

- **Anexo A — Plan de trabajo, Gantt y PERT:** documento "Plan de Trabajo – Grupo N3" presentado a la cátedra el 13/10/2026.
- **Anexo B — Diccionario de datos y diagrama ER:** [`docs/database_dictionary.md`](../database_dictionary.md).
- **Anexo C — Auditoría de protección de datos personales (Ley N° 25.326):** [`docs/compliance/ley_25326_audit.md`](../compliance/ley_25326_audit.md).
- **Anexo D — Informes de seguridad OWASP y Green Software:** [`docs/security/owasp_audit.md`](../security/owasp_audit.md) y [`docs/sustainability/green_software_report.md`](../sustainability/green_software_report.md).
- **Anexo E — Manual de usuario y guía de operación:** [`docs/manuals/manual_operativo_caps.md`](../manuals/manual_operativo_caps.md).
- **Anexo F — Contratos técnicos, despliegue, guion de defensa y portal de versiones (`Centinela Docs`):** [`docs/README.md`](../README.md), [`docs/specs/00_contracts.md`](../specs/00_contracts.md), [`docs/specs/global_spec.md`](../specs/global_spec.md), [`docs/deploy/vps_playbook.md`](../deploy/vps_playbook.md) y [`docs/defense/demo_script.md`](../defense/demo_script.md).
- **Anexo G — Repositorios del proyecto y releases:** código fuente y documentación versionada (`v1.0.0` / `v1.1.0`) en [https://github.com/Gabiota2806/centinela](https://github.com/Gabiota2806/centinela); planificación y relevamiento de campo en [https://github.com/Gabiota2806/centinela-docs](https://github.com/Gabiota2806/centinela-docs).

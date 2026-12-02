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
| **Lugar y año** | Formosa, 2026 |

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

En los Centros de Atención Primaria de la Salud (CAPS) de Formosa Capital conviven dos problemas: los pacientes se atienden por orden de llegada y no por gravedad clínica, y los brotes de enfermedades estacionales como el dengue se detectan cuando ya saturaron las guardias. Este trabajo presenta **Centinela**, una plataforma web distribuida con arquitectura *Edge-to-Hub* que aborda ambos problemas.

El **nodo local** (Laravel 13, Livewire 4 y PostgreSQL 18 con PostGIS) se instala en cada CAPS y funciona sin internet. Allí se registran los pacientes, se los clasifica automáticamente con el Sistema Manchester de Triage (MTS) de cinco niveles, se ordena la cola médica en tiempo real y se cierra cada consulta con un diagnóstico presuntivo estandarizado. Toda reclasificación manual (*Clinical Override*) queda en una bitácora de auditoría inmutable.

Al cerrarse una consulta, un evento disociado (sin DNI, nombre ni domicilio) viaja mediante el patrón *Outbox* hacia un **Hub analítico** en FastAPI. Allí, un modelo *Random Forest* (Scikit-Learn) que combina casos febriles con lluvias y temperaturas de Open-Meteo estima el riesgo de brote en los 113 barrios oficiales de la ciudad. El riesgo se devuelve al CAPS y se muestra en alertas, un ranking y un mapa coroplético en Leaflet.js.

El desarrollo siguió una metodología ágil de ocho sprints con especificaciones por contrato, relevamiento de campo en un CAPS local y desarrollo guiado por pruebas. El resultado es un sistema funcional respaldado por 646 pruebas automatizadas (PHPUnit, pytest y Node), un modelo predictivo con un *recall* del 89,7 % en riesgo alto sobre datos sintéticos y auditorías de Ley N° 25.326, OWASP y *Green Software*.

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

### 4.2. Objetivos específicos
1. Diseñar e implementar un módulo de ingreso clínico asistido basado en el protocolo Manchester de 5 niveles que automatice la clasificación de riesgo en la sala de espera.
2. Construir un tablero médico reactivo para visualizar y llamar a los pacientes en tiempo real según su prioridad clínica.
3. Modelar una base de datos relacional y geoespacial en PostgreSQL/PostGIS que garantice integridad referencial y eficiencia en las consultas por barrio.
4. Desarrollar un motor analítico en Python con Scikit-Learn que consuma Open-Meteo y detecte anomalías en las consultas por síndrome febril y afecciones respiratorias.
5. Implementar mapas interactivos en Leaflet.js que representen mediante coropletas y mapas de calor las zonas de riesgo de Formosa Capital.
6. Aplicar principios de privacidad por diseño (Ley N° 25.326) y prácticas de *Green Software*.

### 4.3. Alcance

**Incluye:**
- Autenticación con 4 roles: admisión, enfermería de triage, médico de guardia y dirección del CAPS.
- Admisión con padrón local, selector de barrios georreferenciado y prevención de ingresos duplicados.
- Clasificación MTS por signos vitales y discriminadores, ticket imprimible y posición estimada en la cola.
- Re-evaluación y *Clinical Override* con justificación inmediata o diferida, auditados de forma inmutable.
- Cola médica en tiempo real con estados (en espera, llamado, en consulta, completado, cancelado) y consultorio con cierre por diagnóstico presuntivo.
- Ingesta diaria de Open-Meteo con contingencia local de 7 días y parámetros epidemiológicos configurables.
- Telemetría disociada mediante *Outbox* con reintentos exponenciales hacia un Hub FastAPI aislado.
- Modelo *Random Forest* de 3 clases servido por API y sincronización del riesgo hacia el nodo local.
- Panel de alertas, ranking, detalle de barrio y mapa coroplético y de calor.
- Endurecimiento OWASP, auditoría de la Ley N° 25.326, informe de *Green Software*, manual de usuario y despliegue con Docker.

**Queda fuera:**
- Historia clínica electrónica completa e interoperabilidad con sistemas provinciales o nacionales (por ejemplo, SISA).
- Turnos programados.
- Gestión de usuarios desde la interfaz: las cuentas se crean por *seeders* y la pantalla queda planificada.
- Reportes estadísticos exportables (RF10).
- Un tablero ministerial multi-CAPS independiente del nodo local.
- La validación del modelo con datos epidemiológicos reales.

### 4.4. Relación con el problema
Los objetivos 1 y 2 atacan directamente la desorganización de la sala de espera. Los objetivos 4 y 5 atacan la detección tardía de brotes. El objetivo 3 sostiene ambos con una base de datos eficiente y geoespacial, y el objetivo 6 hace viable el proyecto dentro del marco legal y de recursos de un efector público.

---

## 5. Marco Teórico / Estado del Arte

### 5.1. Sistema Manchester de Triage
El Sistema Manchester de Triage (MTS) es un método estandarizado de priorización clínica que asigna a cada paciente uno de cinco niveles de urgencia con un tiempo máximo de espera: rojo (inmediato), naranja (10 minutos), amarillo (60), verde (120) y azul (240). La decisión se apoya en **discriminadores**, que son hallazgos clínicos como vía aérea comprometida, dolor severo o signos de shock, y en los signos vitales (Mackway-Jones et al., 2014). Su carácter algorítmico lo vuelve apto para implementarse como un **Sistema de Soporte a la Decisión Clínica (CDSS)**. Sin embargo, el criterio del profesional debe prevalecer, por lo que los sistemas de triage incorporan la posibilidad de reclasificar con justificación, conocida como *Clinical Override*.

### 5.2. Dengue, clima y vigilancia epidemiológica
El dengue es una arbovirosis transmitida principalmente por *Aedes aegypti*. Las lluvias generan criaderos y las temperaturas elevadas aceleran el ciclo del vector y del virus, lo que produce un **desfase temporal** entre las precipitaciones y el aumento de casos (WHO, 2009). En el proyecto, ese desfase se modeló como una ventana configurable de 7 a 14 días alimentada con registros meteorológicos diarios obtenidos mediante la API abierta de Open-Meteo (Open-Meteo, 2024). La vigilancia sindrómica, que cuenta casos de síndrome febril inespecífico, sospecha de dengue e infección respiratoria aguda antes de la confirmación de laboratorio, permite anticipar la intervención.

### 5.3. Computación en el borde y patrón Outbox
La **computación en el borde** (*edge computing*) procesa los datos cerca de donde se generan, lo que reduce la latencia y la dependencia de la red (Shi et al., 2016). En Centinela, cada CAPS es un nodo de borde autónomo y el análisis agregado ocurre en un Hub central. Para comunicar ambos sin perder eventos ante cortes de red se usa el **patrón Outbox transaccional**: el evento se guarda en una tabla local dentro de la misma transacción que lo origina y un proceso aparte lo envía con reintentos (Richardson, 2018).

### 5.4. Aprendizaje automático con Random Forest
Un *Random Forest* es un conjunto de árboles de decisión entrenados sobre submuestras de los datos y de las variables, cuyas predicciones se combinan por votación (Breiman, 2001). Es robusto frente al sobreajuste, maneja relaciones no lineales y permite interpretar la importancia de las variables, lo que lo hace adecuado para series epidemiológicas tabulares. Se implementó con Scikit-Learn (Pedregosa et al., 2011; Géron, 2022).

### 5.5. Información geoespacial
PostGIS extiende PostgreSQL con tipos y funciones espaciales, como `ST_Contains`, `ST_AsGeoJSON` e índices GIST, y permite asociar cada paciente a su barrio y servir los polígonos en formato GeoJSON (Obe & Hsu, 2021). Leaflet.js, sobre la cartografía libre de OpenStreetMap, representa esos polígonos como coropletas y mapas de calor en el navegador.

### 5.6. Protección de datos y privacidad por diseño
La Ley N° 25.326 clasifica los datos de salud como **sensibles**, exige medidas de seguridad y confidencialidad (arts. 9 y 10) y permite ceder información sin consentimiento cuando se aplica un **procedimiento de disociación** que impide identificar a los titulares (art. 11, inc. 3 e). Complementariamente, la Resolución 47/2018 de la Agencia de Acceso a la Información Pública establece medidas técnicas y organizativas recomendadas para el control de acceso, el registro de actividad, las copias de respaldo y la conservación de datos (Agencia de Acceso a la Información Pública [AAIP], 2018), mientras que la Ley N° 26.529 consagra la confidencialidad del paciente y la conservación de la historia clínica. El enfoque de **privacidad por diseño** propone siete principios, entre ellos privacidad por defecto, privacidad embebida en el diseño y seguridad de extremo a extremo (Cavoukian, 2009).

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

El seguimiento consolidado en el tablero Kanban de Jira cerró los 8 sprints con el **100 % de los puntos de historia completados (266 / 266 SP)** integrados en `develop` a través de 18 *Pull Requests* revisadas:

| Integrante | Puntos de historia (SP) | Estado en Jira | Pull Requests integradas |
| :--- | :---: | :---: | :--- |
| Budiño, Valeria | 90 / 90 (100 %) | Cerrado | PRs #21, #27, #30, #32 (y entregas S1–S3) |
| González, Enrique Maximiliano | 82 / 82 (100 %) | Cerrado | PRs #25, #26, #28, #29, #31 (y entregas S1–S3) |
| Pineda, Antonio Gabriel | 94 / 94 (100 %) | Cerrado | PRs #16, #17, #18, #19, #20, #22, #23, #24, #33 |
| **Total del proyecto** | **266 / 266 (100 %)** | **8 / 8 sprints cerrados** | **18 PRs integradas con CI en verde** |

### 6.3. Roles del equipo
| Integrante | Rol principal | Módulos a cargo |
| :--- | :--- | :--- |
| Budiño, Valeria | Frontend, UX/UI y entregables | Admisión reactiva, ticket, *Clinical Override*, cola médica, consultorio, configuración epidemiológica, alertas y detalle de barrio, auditoría de datos personales, manual e informe |
| González, Enrique Maximiliano | Backend, arquitectura de datos y APIs | PostgreSQL/PostGIS, modelo de datos y auditoría, algoritmo MTS, Open-Meteo, API de inferencia, sincronización de riesgo, API geoespacial, OWASP y Green Software |
| Pineda, Antonio Gabriel | Full Stack, analítica geoespacial y QA | Repositorio y CI, pruebas de integración, telemetría Outbox y anonimización, pipeline de datos y Random Forest, visor Leaflet, despliegue y demo |

### 6.4. Tecnologías y recursos
| Capa | Tecnología |
| :--- | :--- |
| Nodo CAPS | PHP 8.5, Laravel 13, Livewire 4, Alpine.js, Tailwind CSS 3 |
| Base de datos | PostgreSQL 18 + PostGIS 3.7 |
| Hub analítico | Python 3.12, FastAPI, Pydantic, Pandas, Scikit-Learn |
| Mapas | Leaflet.js, Leaflet.heat, OpenStreetMap |
| Clima | API Open-Meteo |
| Infraestructura | Docker Compose, Caddy, GitHub Actions |
| Gestión | Jira Software, GitHub |

Respecto del plan de trabajo, se actualizaron las versiones a las vigentes al momento del desarrollo: Livewire 4 en lugar de 3 y PostgreSQL 18 en lugar de 16.

---

## 7. Desarrollo / Implementación

### 7.1. Arquitectura
```mermaid
flowchart LR
  subgraph CAPS["Nodo CAPS (red local, offline-first)"]
    A[Admisión] --> T[Triage MTS] --> Q[Cola médica] --> C[Consultorio]
    C -- ConsultationCompleted --> AN[AnonymizerService]
    AN --> O[(outbox_telemetry_events)]
    DB[(PostgreSQL + PostGIS<br/>datos identificatorios)]
    D[Panel de alertas y mapa]
  end
  subgraph HUB["Hub analítico (FastAPI)"]
    I[POST /api/v1/telemetry<br/>Pydantic extra=forbid] --> H[(centinela_hub)]
    H --> M[Random Forest] --> R[GET /api/v1/neighborhoods/risks]
  end
  OM[Open-Meteo] --> CAPS
  O -- HTTP(S) + X-CAPS-Key<br/>solo datos disociados --> I
  R -- riesgo por barrio --> D
```
*Figura 1. Arquitectura Edge-to-Hub de Centinela.*

- El **nodo CAPS** concentra toda la operación clínica y los datos identificatorios.
- El **Hub** tiene su propia base de datos (`centinela_hub`), con un rol de PostgreSQL al que se le revocó explícitamente el acceso a la base clínica.
- La comunicación entre ambos es exclusivamente HTTP, autenticada con la cabecera `X-CAPS-Key`.
- Para el despliegue en producción (`deploy/{caps,hub,proxy,scripts}`, documentado en `docs/deploy/vps_playbook.md`), el entorno se organiza en dos redes Docker internas completamente aisladas (`caps_internal` y `hub_internal`, sin puertos de base de datos expuestos al *host*) detrás de un proxy inverso **Caddy 2** encargado de la terminación HTTPS/TLS automática.

### 7.2. Modelado de datos
Las entidades principales son:
- `users`: personal y rol.
- `patients`: datos filiatorios y barrio; con borrado lógico.
- `neighborhoods`: catálogo de **113 polígonos barriales oficiales** de Formosa Capital en SRID 4326 con índice espacial GIST, junto con nivel, probabilidad y fecha de última evaluación de riesgo.
- `triages`: signos vitales en `jsonb`, discriminadores, prioridad algorítmica y final, estado.
- `triage_audit_logs`: reclasificaciones, sin `updated_at` e inmutable.
- `consultations`: diagnóstico presuntivo, notas, indicaciones y resultado.
- `weather_records`: serie climática diaria.
- `epidemiology_settings`: umbrales configurables.
- `outbox_telemetry_events`: eventos pendientes y enviados.

El diccionario de datos completo y el diagrama entidad-relación están en `docs/database_dictionary.md` (Anexo B). Para la cola médica se definió un índice compuesto (`status`, `final_priority`, `created_at`) y un ordenamiento canónico por prioridad, hora de llegada e identificador.

### 7.3. Interfaces y funcionalidades principales
**Admisión y triage.** Un único formulario registra al paciente y su primera evaluación. Mientras se cargan los signos vitales y los discriminadores, el panel lateral muestra en vivo la clasificación MTS, la espera máxima y el criterio que la determinó. Al guardar se emite el ticket con su posición estimada en la cola.

![Formulario de admisión con clasificación en vivo](../manuals/img/04-admision-discriminadores.png)
*Figura 2. Discriminadores Manchester y clasificación sugerida.*

**Clinical Override.** Enfermería y medicina pueden reclasificar con un clic y justificar en el momento o de forma diferida en emergencias. El modelo `TriageAuditLog` intercepta los eventos de actualización y borrado de Eloquent y lanza una excepción, de modo que la bitácora no puede alterarse desde la aplicación.

![Reclasificación con justificación clínica](../manuals/img/09-override-modal.png)
*Figura 3. Ventana de reclasificación auditada.*

**Cola médica y consultorio.** La cola se actualiza cada 5 segundos sin recargar la página y muestra el tiempo restante de cada paciente. El consultorio presenta la ficha clínica y exige un diagnóstico presuntivo del catálogo estandarizado (siete diagnósticos, tres de ellos febriles bajo vigilancia) para cerrar la atención con alta o derivación.

![Cola de atención médica](../manuals/img/12-cola-llamado.png)
*Figura 4. Cola médica con paciente llamado a consultorio.*

**Telemetría disociada.** Al cerrarse la consulta, el evento de dominio `ConsultationCompleted` dispara `AnonymizerService`. Este servicio construye el contenido del evento a partir de una **lista blanca** de campos:
- barrio;
- grupo etario (infante, adolescente, adulto o mayor), calculado a partir de la fecha de nacimiento, que no se transmite;
- prioridad MTS y diagnóstico;
- resumen de síntomas y temperatura;
- fecha del evento.

El evento se guarda en la tabla Outbox, y un *job* lo envía con reintentos exponenciales. Del lado del Hub, el esquema Pydantic con `extra="forbid"` rechaza con un error 422 cualquier campo identificatorio que llegara por error.

**Motor predictivo.** El *pipeline* agrupa la telemetría por semana epidemiológica y barrio y genera variables de desfase climático (`rain_lag_7d`, `rain_lag_14d`, `temp_mean_lag_7d`). Con ellas entrena un `RandomForestClassifier` de tres clases (bajo, moderado y alto). Los hiperparámetros se seleccionaron por validación cruzada temporal, para no usar datos futuros al entrenar. El artefacto (`rf-v1.0`) se sirve desde FastAPI, y un comando programado de Laravel sincroniza el riesgo de cada barrio y emite una alerta interna ante riesgo alto.

**Panel epidemiológico y mapa.** El panel de alertas, el ranking, la tendencia febril y el clima se calculan con consultas agregadas en una cantidad fija de *queries*, independiente del número de barrios. Al tocar un barrio se abre su detalle con recomendaciones operativas. El mapa obtiene un GeoJSON de `GET /api/v1/geo/neighborhoods` (generado con `ST_AsGeoJSON`) y colorea los barrios según su riesgo, conservando una caché local en `localStorage` para tolerar cortes temporales. Para la demostración reproducible sin conexión a Internet se incorporó un sembrador determinístico e idempotente (`DemoScenarioSeeder`, sin dependencia de *Faker*) acompañado de un guion operativo cronometrado en cinco actos (`docs/defense/demo_script.md`).

![Panel de alertas epidemiológicas](../manuals/img/19-dashboard-alertas.png)
*Figura 5. Alertas, métricas y ranking de barrios por riesgo.*

![Mapa coroplético de riesgo por barrio](../manuals/img/20-mapa-barrios.png)
*Figura 6. Mapa de Formosa Capital coloreado por nivel de riesgo.*

### 7.4. Código relevante
El cálculo de casos febriles por barrio resuelve en una sola consulta lo que, hecho por barrio, generaría un problema N+1:

```php
$counts = $this->closedConsultations(CarbonImmutable::now()->subDays(self::WINDOW_DAYS))
    ->groupBy('patients.neighborhood_id')
    ->select('patients.neighborhood_id')
    ->selectRaw('count(*) as total_7d')
    ->selectRaw('count(*) filter (where consultations.diagnosis in (?, ?, ?)) as febrile_7d', $febriles);

return DB::table('neighborhoods')
    ->leftJoinSub($counts, 'c', 'c.neighborhood_id', '=', 'neighborhoods.id');
```

La disociación se apoya en una lista blanca y no en una lista negra: lo que no está explícitamente permitido no sale del CAPS. El código fuente completo y la documentación técnica se encuentran en [https://github.com/Gabiota2806/centinela](https://github.com/Gabiota2806/centinela), complementados por el repositorio de planificación y relevamiento de campo en [https://github.com/Gabiota2806/centinela-docs](https://github.com/Gabiota2806/centinela-docs).

---

## 8. Resultados y Pruebas

### 8.1. Resultados obtenidos
| Requerimiento | Estado | Observación |
| :--- | :---: | :--- |
| RF01 Usuarios y control de acceso por rol | Cumplido | 4 roles con autorización en rutas y componentes. El nivel ministerial se representa con el rol de dirección |
| RF02 Registro de pacientes | Cumplido | Padrón local, búsqueda por DNI y bloqueo de ingresos duplicados |
| RF03 Triage MTS automatizado | Cumplido | 5 niveles por signos vitales y discriminadores |
| RF04 Cola médica en tiempo real | Cumplido | Actualización cada 5 s y estados completos |
| RF05 Cierre con diagnóstico | Cumplido | Catálogo de 7 diagnósticos, obligatorio |
| RF06 Ingesta meteorológica | Cumplido | Cron diario con contingencia local de 7 días |
| RF07 Motor predictivo | Cumplido con datos sintéticos | Ver 8.3 |
| RF08 Mapa geoespacial | Cumplido | Coropletas, mapa de calor y detalle sobre 113 barrios oficiales |
| RF09 Alertas sanitarias | Cumplido | Avisos de riesgo alto, umbral febril y lluvia |
| RF10 Reportes y exportación | Parcial | Métricas en pantalla, sin exportación |
| RF11 Clinical Override auditado | Cumplido | Bitácora inmutable con justificación diferida |
| RF12 Telemetría asíncrona offline | Cumplido | Outbox con reintentos exponenciales |
| RNF01 Ley N° 25.326 | Cumplido con observaciones | Ver 8.4 |
| RNF02 Responsive | Cumplido | Verificado en escritorio y tablet (768 px) |
| RNF03 Rendimiento < 1,5 s | Cumplido | Ver 8.2 |
| RNF04 Green Software | Cumplido | 158,5 MiB RAM, SCI ≈ 1,04 gCO₂eq/episodio y presupuesto SQL O(1) (Anexo D) |
| RNF05 Seguridad OWASP | Cumplido | 10 categorías evaluadas, cabeceras seguras y rate limiting dual (Anexo D) |
| RNF06 Offline-first | Cumplido | La operación clínica no depende de internet |

### 8.2. Estrategias de prueba y validación
- **Pruebas automatizadas (646 pruebas en verde al cierre del Sprint 8):**
  - **59 archivos de PHPUnit con 565 pruebas (3.183 aserciones):** pruebas unitarias, de integración con PostGIS, componentes Livewire, cumplimiento normativo (`PersonalDataProtectionTest`), hardening de seguridad (`OwaspHardeningTest`, `SecurityHeadersMiddlewareTest`), presupuesto SQL (`QueryEfficiencyBudgetTest`) y una suite integral de punta a punta (`FullSystemE2ETest`) que valida el circuito clínico y epidemiológico completo en modo *offline-first*.
  - **57 pruebas de `pytest` en el Hub (6 archivos):** validación de contratos, rechazo HTTP `422` de campos identificatorios, ausencia de *data leakage* en el *pipeline* temporal, unificación de *routers* y latencia de inferencia.
  - **24 pruebas de Node (`node --test`, 4 archivos):** lógica del visor Leaflet, sanitización anti-XSS, caché *offline*, rendimiento a 60 fps y ausencia de fugas de memoria sobre un conjunto sintético de 105 polígonos.
- **Integración continua:** cada *Pull Request* ejecuta estilo, *build*, pruebas JS y PHPUnit sobre PostgreSQL/PostGIS.
- **Validación de campo, QA manual y ensayo de defensa:** los requerimientos iniciales se contrastaron con la entrevista al personal de enfermería del CAPS "Dr. Luis María Codda". Además, cada historia de usuario se cerró con una guía de QA en navegador verificando ausencia de errores en consola y *logs*, respuesta en escritorio y tablet (`768 px`) y casos límite (como concurrencia al cerrar una consulta desde dos pestañas), consolidados en un ensayo integral *offline* en cinco actos (`docs/defense/demo_script.md`).
- **Rendimiento, seguridad y sustentabilidad:**
  - **Inferencia del modelo:** `< 200 ms` verificado automáticamente en lote sobre los **113 barrios oficiales** (73,8 ms individual y 27,3 ms en lote de referencia de 24 barrios).
  - **Pantallas principales del nodo:** entre `57,7` y `207,7 ms` de servidor, con complejidad SQL O(1) verificada automáticamente en CI (`QueryEfficiencyBudgetTest`).
  - **Consulta espacial PostGIS (`ST_Contains`) con índice GIST sobre 113 barrios:** `1,33 ms` frente a `24,34 ms` en recorrido secuencial (**18,3 veces más rápida**, −94,5 % de tiempo de CPU).
  - **Cola médica con índice compuesto sobre 5.030 episodios:** `0,25 ms`.
  - **Hardening OWASP Top 10 (2021):** alineado con prácticas de desarrollo ágil seguro (Hernández Bejarano, 2020), se implementó `SecurityHeadersMiddleware` (CSP, HSTS condicional, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP y supresión de `X-Powered-By`) y *rate limiting* dual (`5/min` por cuenta+IP y `20/min` por IP para entornos NAT de CAPS), con 0 vulnerabilidades en `npm audit` y evaluación documentada de `composer audit` (Anexo D).
  - **Software sustentable (*Green Software*, ISO/IEC 21031):** el stack operativo del nodo CAPS consume **158,5 MiB de RAM** y **0,08 % de CPU** en estado basal, con una intensidad de carbono estimada **SCI ≈ 1,04 gCO₂eq por episodio clínico**, lo que representa una reducción neta superior al **85 %** frente al circuito tradicional en papel A4 y permite reutilizar equipos institucionales existentes (Anexo D).

### 8.3. Evaluación del modelo predictivo
El modelo se evaluó sobre un **año completo no visto** durante el entrenamiento (diciembre de 2025 a noviembre de 2026) de la serie sintética:

| Métrica | Valor |
| :--- | :---: |
| Exactitud (*accuracy*) | 71,41 % |
| F1 macro | 0,6897 (validación cruzada temporal: 0,6812) |
| *Recall* de la clase "riesgo alto" | 89,72 % (323 de 360 semanas-barrio) |
| Semanas de brote clasificadas como "riesgo bajo" | 0 |

Para la vigilancia, el error más costoso es no detectar un brote. Por eso se priorizó el *recall* de la clase alta, aun a costa de algunas falsas alarmas.

### 8.4. Cumplimiento de la protección de datos
La auditoría técnica contrastada frente a la Ley N° 25.326 y las medidas recomendadas por la Resolución 47/2018 (AAIP, 2018) verificó 15 controles con evidencia en código y pruebas automatizadas, y registró 13 hallazgos (Anexo C).

- **Hallazgo crítico corregido:** el formulario de registro público heredado del kit de autenticación permitía a cualquier persona en la red del CAPS crearse una cuenta con acceso al padrón de pacientes. Se eliminó y se cubrió con pruebas.
- **Pendientes antes de operar con datos reales:**
  - contraseñas obligatorias en las cuentas de demostración;
  - HTTPS en la red local;
  - catálogo cerrado de síntomas para la telemetría;
  - las obligaciones organizativas del responsable de la base (inscripción ante la AAIP, aviso al paciente y política de conservación).

### 8.5. Evaluación frente a los objetivos
- **Objetivos 1 a 3 y 5:** se cumplieron en su totalidad.
- **Objetivo 4:** se cumplió en su dimensión técnica (pipeline, modelo e inferencia integrados), con la salvedad de que se validó sobre datos sintéticos.
- **Objetivo 6:** se cumplió en el diseño y quedó documentado con evidencia verificable, con un plan de remediación para los hallazgos pendientes.

### 8.6. Limitaciones encontradas
- **Datos:** la ausencia de datos clínicos reales impide estimar el desempeño epidemiológico verdadero del modelo.
- **Integración:**
  - Al integrar módulos desarrollados en paralelo surgieron incompatibilidades de configuración entre la telemetría y el cliente del Hub, que requirieron corrección posterior.
  - La comunicación entre ramas paralelas exigió contratos congelados y disciplina en la trazabilidad.
- **Interfaz:**
  - Hubo errores sutiles de los componentes reactivos; por ejemplo, un formulario que quedaba fuera de la raíz del componente y no guardaba los datos. Se detectaron recién en la validación manual, lo que reforzó la necesidad de probar las acciones y no solo el renderizado.
  - La gestión de usuarios desde la interfaz y la exportación de reportes quedaron fuera del tiempo disponible.

---

## 9. Conclusiones y Trabajos Futuros

### 9.1. Reflexiones
Centinela demuestra que es posible ordenar la atención del primer nivel por gravedad clínica y, con los mismos registros, alimentar una vigilancia epidemiológica anticipada, sin que la identidad de los pacientes salga del centro de salud. La arquitectura *Edge-to-Hub* resultó la decisión central del proyecto: resolvió a la vez la resiliencia frente a cortes de conectividad y la restricción legal sobre datos sensibles.

En lo metodológico, congelar los contratos antes de paralelizar permitió que tres personas desarrollaran módulos interdependientes al mismo tiempo. El desarrollo guiado por pruebas, junto con la integración continua, dio la confianza necesaria para refactorizar e integrar sin regresiones. A la vez, la experiencia mostró que las pruebas automatizadas no reemplazan la validación manual de la experiencia de uso.

Desde la experiencia del equipo, construir Centinela implicó dar el salto desde proyectos académicos acotados hacia un sistema distribuido con restricciones reales de salud pública, privacidad legal y conectividad intermitente. El relevamiento en el CAPS "Dr. Luis María Codda" nos obligó a contrastar nuestras suposiciones iniciales con la rutina concreta de la enfermería de guardia, redefiniendo flujos clave como la unificación de admisión y triage o el *Clinical Override* con justificación diferida. La mayor dificultad estuvo en coordinar tres líneas de desarrollo en paralelo sobre tecnologías distintas (Laravel/Livewire, PostGIS, FastAPI/Scikit-Learn y Leaflet) sin romper integraciones; superarla exigió disciplina en contratos escritos, revisión cruzada de cada *Pull Request* y respeto estricto por las pruebas automatizadas y el QA manual. Ese aprendizaje colaborativo —sumado a la comunicación técnica continua entre perfiles de frontend, backend y analítica— constituyó el principal valor formativo del proyecto.

### 9.2. Aportes realizados
- Una herramienta de código abierto, sin costos de licencia, desplegable en equipamiento existente de los CAPS.
- Un circuito de triage estandarizado y auditado que vuelve visible y equitativo el orden de atención.
- Un modelo de integración entre atención primaria y vigilancia que respeta la Ley N° 25.326 por diseño.
- Documentación reutilizable: contratos técnicos, auditoría de cumplimiento, informe de sustentabilidad y manual de usuario.

### 9.3. Posibles mejoras y continuidad
1. **Validación con datos reales.** Validar el modelo con datos epidemiológicos reales, en convenio con la autoridad sanitaria provincial, y reentrenarlo periódicamente.
2. **Gestión de usuarios y cuentas.** Pantalla de gestión de usuarios para la dirección, con baja lógica, y contraseñas obligatorias en producción.
3. **Seguridad y privacidad.** HTTPS en la red local, cifrado de copias de respaldo, catálogo cerrado de síntomas y fechas truncadas en la telemetría.
4. **Reportes.** Exportación de reportes estadísticos (RF10) y tablero ministerial multi-CAPS.
5. **Interoperabilidad.** Integración con los sistemas nacionales de vigilancia y con la historia clínica electrónica provincial.
6. **Usabilidad con personal real.** Pruebas de usabilidad con personal de los CAPS y medición del impacto en los tiempos de espera.

---

## 10. Bibliografía

Agencia de Acceso a la Información Pública. (2018). *Resolución 47/2018: Medidas de seguridad recomendadas para el tratamiento y conservación de los datos personales*. Boletín Oficial de la República Argentina.

Beck, K. (2003). *Test-driven development: By example*. Addison-Wesley.

Breiman, L. (2001). Random forests. *Machine Learning, 45*(1), 5–32. https://doi.org/10.1023/A:1010933404324

Cavoukian, A. (2009). *Privacy by design: The 7 foundational principles*. Information and Privacy Commissioner of Ontario.

Géron, A. (2022). *Hands-on machine learning with Scikit-Learn, Keras, and TensorFlow* (3rd ed.). O'Reilly Media.

Green Software Foundation. (2023). *Software Carbon Intensity (SCI) specification* (v1.0). https://greensoftware.foundation/

Hernández Bejarano, M. (2020). *Ciclo de vida de desarrollo ágil de software seguro*. Fundación Universitaria Los Libertadores. https://elibro.net/es/lc/unne/titulos/197008

Ley N° 25.326. (2000). *Protección de los datos personales*. Boletín Oficial de la República Argentina.

Ley N° 26.529. (2009). *Derechos del paciente en su relación con los profesionales e instituciones de la salud*. Boletín Oficial de la República Argentina.

Mackway-Jones, K., Marsden, J., & Windle, J. (Eds.). (2014). *Emergency triage: Manchester Triage Group* (3rd ed.). BMJ Books; Wiley-Blackwell.

Ministerio de Salud de la Nación. (2022). *Manual de normas y procedimientos de vigilancia y control de eventos de notificación obligatoria: Actualización 2022*. Dirección de Epidemiología, República Argentina. https://www.argentina.gob.ar/salud/epidemiologia

Obe, R. O., & Hsu, L. S. (2021). *PostGIS in action* (3rd ed.). Manning Publications.

Open-Meteo. (2024). *Weather API documentation*. https://open-meteo.com/en/docs

Pedregosa, F., Varoquaux, G., Gramfort, A., Michel, V., Thirion, B., Grisel, O., Blondel, M., Prettenhofer, P., Weiss, R., Dubourg, V., Vanderplas, J., Passos, A., Cournapeau, D., Brucher, M., Perrot, M., & Duchesnay, É. (2011). Scikit-learn: Machine learning in Python. *Journal of Machine Learning Research, 12*, 2825–2830.

Pressman, R. S. (2010). *Ingeniería del software: Un enfoque práctico* (7.ª ed.). McGraw-Hill.

Richardson, C. (2018). *Microservices patterns*. Manning Publications.

Shi, W., Cao, J., Zhang, Q., Li, Y., & Xu, L. (2016). Edge computing: Vision and challenges. *IEEE Internet of Things Journal, 3*(5), 637–646. https://doi.org/10.1109/JIOT.2016.2579198

Sommerville, I. (2011). *Ingeniería de software* (9.ª ed.). Pearson Educación.

World Health Organization. (2009). *Dengue: Guidelines for diagnosis, treatment, prevention and control*. https://apps.who.int/iris/handle/10665/44188

---

## 11. Anexos

- **Anexo A — Plan de trabajo, Gantt y PERT:** documento "Plan de Trabajo – Grupo N3" presentado a la cátedra el 13/10/2026.
- **Anexo B — Diccionario de datos y diagrama ER:** [`docs/database_dictionary.md`](../database_dictionary.md).
- **Anexo C — Auditoría de protección de datos personales (Ley N° 25.326):** [`docs/compliance/ley_25326_audit.md`](../compliance/ley_25326_audit.md).
- **Anexo D — Informes de seguridad OWASP y Green Software:** [`docs/security/owasp_audit.md`](../security/owasp_audit.md) y [`docs/sustainability/green_software_report.md`](../sustainability/green_software_report.md).
- **Anexo E — Manual de usuario y guía de operación:** [`docs/manuals/manual_operativo_caps.md`](../manuals/manual_operativo_caps.md).
- **Anexo F — Contratos técnicos, despliegue y guion de defensa:** [`docs/specs/00_contracts.md`](../specs/00_contracts.md), [`docs/specs/global_spec.md`](../specs/global_spec.md), [`docs/deploy/vps_playbook.md`](../deploy/vps_playbook.md) y [`docs/defense/demo_script.md`](../defense/demo_script.md).
- **Anexo G — Repositorios del proyecto:** código fuente y documentación técnica en [https://github.com/Gabiota2806/centinela](https://github.com/Gabiota2806/centinela); documentación de planificación y relevamiento de campo en [https://github.com/Gabiota2806/centinela-docs](https://github.com/Gabiota2806/centinela-docs).

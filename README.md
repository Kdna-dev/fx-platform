# Neix FX-Platform

Plataforma de monitoreo de divisas en tiempo real con sistema de alertas personalizadas. Este proyecto utiliza WebSockets para la entrega de datos de baja latencia y un motor de procesamiento asíncrono en PHP.

## 📋 Tabla de Contenidos
- [Características Principales](#características-principales)
- [Arquitectura del Sistema](#arquitectura-del-sistema)
- [Stack Tecnológico](#stack-tecnológico)
- [Instalación y Despliegue](#instalación-y-despliegue)
- [Guía de Uso](#guía-de-uso)
- [Comandos de utilidad (mantenimiento)](#comandos-de-utilidad-mantenimiento)

---

## Características Principales

* **Streaming en Tiempo Real:** Actualización de precios mediante WebSockets (Protocolo TCP).
* **Sistema de Alertas Multi-Usuario:** Configuración de objetivos de precio (`above`/`below`) con notificaciones privadas.
* **Visual Feedback:** Interfaz dinámica con efectos de destello (*flash*) ante cambios de volatilidad.
* **Sincronización Inteligente:** Persistencia de configuraciones en base de datos MySQL y carga en memoria del servidor para máximo rendimiento.

## Arquitectura del Sistema

El proyecto sigue una arquitectura de microservicios orquestada con Docker:

1.  **Servidor WebSocket (PHP):** Motor que genera precios sintéticos, gestiona las conexiones de clientes y evalúa las condiciones de las alertas en cada tick.
2.  **Dashboard (Web):** Interfaz SPA-like que consume el flujo de datos y permite la gestión local de configuraciones.
3.  **Base de Datos (MySQL):** Almacenamiento persistente de usuarios e histórico de alertas disparadas.



---

## Stack Tecnológico

* **Backend:** PHP 8.x (Native Sockets)
* **Frontend:** HTML5, CSS3 (Animations), Vanilla JavaScript
* **Base de Datos:** MySQL 8.0
* **Infraestructura:** Docker & Docker Compose

---

## Instalación y Despliegue

Siga estos pasos para poner en marcha el entorno de desarrollo:

## Pasos para ejecutar el proyecto

### Clonacion del proyecto

```
git clone https://github.com/Kdna-dev/fx-platform.git
```

### Moverse a la carpeta del proyecto

```
cd fx-platform
```

### Ejecucion de proyecto en docker

Asegúrese de tener Docker Desktop instalado y ejecutándose:
```
docker-compose up -d
```

### Creacion de usuarios y datos iniciales en db

Este comando cargará la estructura de tablas y los usuarios iniciales:
```
docker exec -i neix_mysql mysql -u root -proot fx_platform < database/schema.sql
```

### Logueo y usuarios iniciales

| Username | password
| --- | ---
| bob | 1234
| alice | 1234

Una vez desplegado, acceda a la plataforma vía: 👉 [Proyecto](http://localhost:8080/index.php)

```
http://localhost:8080/index.php
```

## Guía de Uso

- Configuración Local: Haga clic en el icono de engranaje (⚙️) de cualquier instrumento. Defina su precio objetivo y condición.

- Sincronización: Las alertas configuradas localmente deben ser enviadas al servidor mediante el botón "🚀 Sincronizar Alertas con Servidor".

- Monitoreo: El servidor evaluará en tiempo real cada movimiento de precio. Cuando se alcance el objetivo, recibirá una notificación privada en su Centro de Notificaciones.

- Estado Visual: Los instrumentos con alertas activas mostrarán un icono de campana (🔔) en la tabla.

## Comandos de utilidad (mantenimiento)

Visualizacion de logs del web socket
```
docker logs -f neix_ws
```

Reiniciar el servidor socket
```
docker-compose restart neix_ws
```

Apagar servidor
```
docker-compose down
```



<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function conectarDB() {
    $host = "localhost";
    $usuario = "u881824383_skopp";
    $clave = "Slpc2901#$";
    $bd = "u881824383_yopracticandoo";

    $conexion = new mysqli($host, $usuario, $clave, $bd);
    $conexion->set_charset("utf8mb4");
    $conexion->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

    if ($conexion->connect_error) {
        error_log("Error de conexión: " . $conexion->connect_error);
        return false;
    }

    return $conexion;
}

// Función para verificar si el usuario ha iniciado sesión
function verificarSesion() {
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: index.php");
        exit;
    }
}

// Función para verificar si un usuario está verificado
function usuarioEstaVerificado($usuario_id) {
    $conexion = conectarDB();
    if (!$conexion) return false;

    $query = "SELECT COUNT(*) FROM verificacion_cuenta WHERE usuario_id = ? AND usado = 1";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        $conexion->close();
        return false;
    }
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $count = $resultado->fetch_row()[0];

    $stmt->close();
    $conexion->close();

    return $count > 0;
}

// Función para eliminar usuarios no verificados y tokens expirados después de 5 minutos
function eliminarUsuariosNoVerificados() {
    $conexion = conectarDB();
    if (!$conexion) {
        error_log("Error: No se pudo conectar a la base de datos para eliminar usuarios no verificados.");
        return false;
    }

    $resultado = true;

    // 1. Eliminar registros de registro_temporal que tengan más de 5 minutos
    $query = "DELETE FROM registro_temporal WHERE fecha_registro < DATE_SUB(NOW(), INTERVAL 5 MINUTE)";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error al preparar la eliminación de registro_temporal: " . $conexion->error);
        $conexion->close();
        return false;
    }
    if ($stmt->execute()) {
        $affected_rows = $stmt->affected_rows;
        error_log("Eliminados $affected_rows registros de registro_temporal (más de 5 minutos).");
    } else {
        error_log("Error al eliminar registros de registro_temporal: " . $stmt->error);
        $resultado = false;
    }
    $stmt->close();

    // 2. Eliminar usuarios no verificados de registro_usuarios después de 5 minutos
    $query = "DELETE FROM registro_usuarios WHERE verificado = 0 AND fecha_registro < DATE_SUB(NOW(), INTERVAL 5 MINUTE)";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error al preparar la eliminación de registro_usuarios: " . $conexion->error);
        $conexion->close();
        return false;
    }
    if ($stmt->execute()) {
        $affected_rows = $stmt->affected_rows;
        error_log("Eliminados $affected_rows usuarios no verificados de registro_usuarios (más de 5 minutos).");
    } else {
        error_log("Error al eliminar usuarios de registro_usuarios: " . $stmt->error);
        $resultado = false;
    }
    $stmt->close();

    // 3. Eliminar tokens expirados de verificacion_cuenta después de 5 minutos
    $query = "DELETE FROM verificacion_cuenta WHERE fecha_expiracion < NOW() AND usado = 0";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error al preparar la eliminación de verificacion_cuenta: " . $conexion->error);
        $conexion->close();
        return false;
    }
    if ($stmt->execute()) {
        $affected_rows = $stmt->affected_rows;
        error_log("Eliminados $affected_rows tokens expirados de verificacion_cuenta (más de 5 minutos).");
    } else {
        error_log("Error al eliminar tokens de verificacion_cuenta: " . $stmt->error);
        $resultado = false;
    }
    $stmt->close();

    // 4. Eliminar tokens de verificacion_cuenta asociados a usuarios eliminados
    $query = "DELETE vc FROM verificacion_cuenta vc
              LEFT JOIN registro_usuarios ru ON vc.usuario_id = ru.id
              LEFT JOIN registro_temporal rt ON vc.usuario_id = rt.id
              WHERE ru.id IS NULL AND rt.id IS NULL";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error al preparar la eliminación de tokens huérfanos en verificacion_cuenta: " . $conexion->error);
        $conexion->close();
        return false;
    }
    if ($stmt->execute()) {
        $affected_rows = $stmt->affected_rows;
        error_log("Eliminados $affected_rows tokens huérfanos de verificacion_cuenta.");
    } else {
        error_log("Error al eliminar tokens huérfanos de verificacion_cuenta: " . $stmt->error);
        $resultado = false;
    }
    $stmt->close();

    $conexion->close();
    return $resultado;
}

// Nueva función para eliminar tokens de recuperación de contraseña expirados
function eliminarTokensRecuperacionExpirados() {
    $conexion = conectarDB();
    if (!$conexion) {
        error_log("Error: No se pudo conectar a la base de datos para eliminar tokens de recuperación expirados.");
        return false;
    }

    $query = "DELETE FROM recuperacion_contrasena WHERE fecha_expiracion < NOW() AND usado = 0";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error al preparar la eliminación de recuperacion_contrasena: " . $conexion->error);
        $conexion->close();
        return false;
    }
    if ($stmt->execute()) {
        $affected_rows = $stmt->affected_rows;
        error_log("Eliminados $affected_rows tokens expirados de recuperacion_contrasena.");
    } else {
        error_log("Error al eliminar tokens de recuperacion_contrasena: " . $stmt->error);
        $conexion->close();
        return false;
    }
    $stmt->close();

    // Eliminar tokens huérfanos asociados a usuarios eliminados
    $query = "DELETE rc FROM recuperacion_contrasena rc
              LEFT JOIN registro_usuarios ru ON rc.usuario_id = ru.id
              WHERE ru.id IS NULL";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error al preparar la eliminación de tokens huérfanos en recuperacion_contrasena: " . $conexion->error);
        $conexion->close();
        return false;
    }
    if ($stmt->execute()) {
        $affected_rows = $stmt->affected_rows;
        error_log("Eliminados $affected_rows tokens huérfanos de recuperacion_contrasena.");
    } else {
        error_log("Error al eliminar tokens huérfanos de recuperacion_contrasena: " . $stmt->error);
        $conexion->close();
        return false;
    }
    $stmt->close();

    $conexion->close();
    return true;
}

function checkFavorito($item_id, $tipo) {
    if (!isset($_SESSION['usuario_id'])) {
        return false;
    }

    $conexion = conectarDB();
    $usuario_id = $_SESSION['usuario_id'];

    $query = "SELECT id FROM favoritos WHERE usuario_id = ? AND tipo = ? AND item_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("isi", $usuario_id, $tipo, $item_id);
    $stmt->execute();
    $resultado = $stmt->get_result();

    $existe = $resultado->num_rows > 0;
    $conexion->close();

    return $existe;
}

/**
 * Guarda o actualiza la información de la suscripción/pago en la base de datos.
 * @return bool True en caso de éxito, False en caso de error.
 */
function guardarSuscripcion($email, $nombreEmpresa, $plan, $metodoPago, $monto, $fechaPago, $sessionId, $paymentIntentId) {
    $conexion = conectarDB();
    if ($conexion->connect_error) return false;

    $sql = "INSERT INTO dashboard
                    (email_empresa, nombre_empresa, plan_activo, metodo_pago_ultimo, monto_ultimo, fecha_ultimo_pago, stripe_session_id, stripe_payment_intent_id, fecha_actualizacion, estado_pago)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'completado')
                ON DUPLICATE KEY UPDATE
                    nombre_empresa = VALUES(nombre_empresa),
                    plan_activo = VALUES(plan_activo),
                    metodo_pago_ultimo = VALUES(metodo_pago_ultimo),
                    monto_ultimo = VALUES(monto_ultimo),
                    fecha_ultimo_pago = VALUES(fecha_ultimo_pago),
                    stripe_payment_intent_id = VALUES(stripe_payment_intent_id),
                    fecha_actualizacion = NOW(),
                    estado_pago = 'completado'";

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("ssssssss", $email, $nombreEmpresa, $plan, $metodoPago, $monto, $fechaPago, $sessionId, $paymentIntentId);

    $resultado = $stmt->execute();
    $conexion->close();

    return $resultado;
}

/**
 * Verifica si una sesión de Stripe ya ha sido procesada para evitar duplicados.
 * @param string $sessionId El ID de la sesión de Stripe.
 * @return bool True si ya fue procesada, False en caso contrario.
 */
function yaFueProcesado($sessionId) {
    $conexion = conectarDB();
    if ($conexion->connect_error) return false;

    $query = "SELECT id FROM dashboard WHERE stripe_session_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("s", $sessionId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $conexion->close();

    return $resultado->num_rows > 0;
}

/**
 * Crea una notificación en la base de datos
 * @param int $usuario_id ID del usuario que recibirá la notificación
 * @param string $tipo Tipo de notificación
 * @param string $titulo Título de la notificación
 * @param string $mensaje Mensaje de la notificación
 * @param string $enlace Enlace relacionado con la notificación
 * @param string $datos_adicionales Datos adicionales en formato JSON
 * @return bool True si la notificación se creó exitosamente
 */
function crearNotificacion($usuario_id, $tipo, $titulo, $mensaje, $enlace = '', $datos_adicionales = '') {
    $conexion = conectarDB();
    if (!$conexion) return false;

    $query = "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, datos_adicionales) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        $conexion->close();
        return false;
    }

    $stmt->bind_param("isssss", $usuario_id, $tipo, $titulo, $mensaje, $enlace, $datos_adicionales);
    $resultado = $stmt->execute();
    
    $stmt->close();
    $conexion->close();
    
    return $resultado;
}

// Agregar función para insertar token de verificación de cuenta con caducidad de 5 minutos
function insertarTokenVerificacionCuenta($usuario_id, $token, $fecha_expiracion = null) {
    $conexion = conectarDB();
    if (!$conexion) return false;

    // Marcar tokens anteriores como usados para el mismo usuario
    $updateQuery = "UPDATE verificacion_cuenta SET usado = 1 WHERE usuario_id = ? AND usado = 0";
    $updateStmt = $conexion->prepare($updateQuery);
    $updateStmt->bind_param("i", $usuario_id);
    $updateStmt->execute();
    $updateStmt->close();

    // Usar una expiración de 5 minutos si no se proporciona una fecha
    if ($fecha_expiracion === null) {
        $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+5 minutes'));
    }

    // Insertar nuevo token
    $query = "INSERT INTO verificacion_cuenta (usuario_id, token, fecha_expiracion, usado) VALUES (?, ?, ?, 0)";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        $conexion->close();
        return false;
    }
    $stmt->bind_param("iss", $usuario_id, $token, $fecha_expiracion);
    $resultado = $stmt->execute();
    $stmt->close();
    $conexion->close();
    return $resultado;
}

function generarCodigoVerificacion($longitud = 6) {
    $caracteres = '0123456789';
    $codigo = '';
    for ($i = 0; $i < $longitud; $i++) {
        $codigo .= $caracteres[random_int(0, strlen($caracteres) - 1)];
    }
    return $codigo;
}

/**
 * Obtiene la lista completa de carreras disponibles
 * Consolidado de todas las universidades (UNISON, ITH, UTH, UVM, TecMilenio, UDS, ITESM, Vizcaya, CEUNO, UNIDEP, UES, UNILIDER, UNID)
 * @return array Lista de carreras ordenadas alfabéticamente
 */
function obtenerCarreras() {
    return [
        "Administración",
        "Administración de Empresas",
        "Administración de Empresas Turísticas",
        "Administración de Negocios Internacionales",
        "Administración de Tecnologías de la Información",
        "Administración Empresarial",
        "Administración Pública",
        "Administración Turística y Hotelera",
        "Administración y Gestión Empresarial",
        "Aeronáutica",
        "Aeronáutica en Manufactura",
        "Agronegocios",
        "Antropología",
        "Arquitectura",
        "Artes Escénicas",
        "Artes Plásticas",
        "Biología",
        "Biotecnología",
        "Biotecnología Acuática",
        "Ciencias de la Comunicación",
        "Ciencias de la Educación",
        "Ciencias de la Computación",
        "Ciencias Genómicas",
        "Ciencias Nutricionales",
        "Ciencias Políticas",
        "Ciencias y Técnicas de la Comunicación",
        "Cirujano Dentista",
        "Comercio Exterior y Aduanas",
        "Comercio Internacional",
        "Comercio Internacional y Aduanas",
        "Comercio y Logística Internacionales",
        "Comercio y Negocios Internacionales",
        "Comunicación y Medios Digitales",
        "Contabilidad",
        "Contabilidad Financiera",
        "Contabilidad y Estrategia Financiera",
        "Contabilidad y Finanzas",
        "Contaduría",
        "Contaduría Pública",
        "Contaduría Pública y Finanzas",
        "Cosmetología",
        "Creación y Desarrollo de Empresas",
        "Criminología",
        "Cultura Física y Deporte",
        "Derecho",
        "Derecho y Ciencias Jurídicas",
        "Desarrollo de Software",
        "Diseño de la Moda e Industria del Vestido",
        "Diseño de Modas",
        "Diseño Gráfico",
        "Diseño Gráfico y Animación",
        "Diseño Industrial",
        "Diseño Multimedia",
        "Diseño y Comunicación Gráfica",
        "Ecología",
        "Economía",
        "Educación",
        "Energía y Desarrollo Sostenible",
        "Enfermería",
        "Enseñanza del Inglés",
        "Entrenamiento Deportivo",
        "Estrategia y Transformación de Negocios",
        "Finanzas",
        "Finanzas e Inversiones",
        "Física",
        "Física Médica",
        "Fisioterapia",
        "Gastronomía",
        "Gastronomía Internacional",
        "Geociencias",
        "Geología",
        "Gestión Empresarial",
        "Gestión y Desarrollo de Negocios",
        "Historia",
        "Horticultura",
        "Informática",
        "Ing. Agrónomo",
        "Ing. Ambiental",
        "Ing. Biomédica",
        "Ing. Civil",
        "Ing. Eléctrica",
        "Ing. Electrónica",
        "Ing. en Ciencias Ambientales",
        "Ing. en Energías Renovables",
        "Ing. en Geociencias",
        "Ing. en Materiales",
        "Ing. en Semiconductores",
        "Ing. en Sistemas de Información",
        "Ing. en Tecnología de Alimentos",
        "Ing. en Tecnología Electrónica",
        "Ing. Gestión Empresarial",
        "Ing. Industrial",
        "Ing. Industrial en Manufactura",
        "Ing. Industrial y Calidad",
        "Ing. Industrial y de Sistemas",
        "Ing. Industrial y Logística",
        "Ing. Innovación y Desarrollo",
        "Ing. Mecánica",
        "Ing. Mecánica Industrial",
        "Ing. Mecatrónica",
        "Ing. Mecatrónica con Enfoque Automotriz",
        "Ing. Metalúrgica",
        "Ing. Minero",
        "Ing. Químico",
        "Ing. Software",
        "Ing. Tecnologías Computacionales",
        "Lenguas Extranjeras",
        "Lingüística",
        "Literaturas Hispánicas",
        "Logística",
        "Logística de Negocios",
        "Logística y Cadena de Suministro",
        "Mantenimiento Industrial",
        "Manufactura y Robótica",
        "Matemáticas",
        "Mecánica",
        "Mecatrónica",
        "Medicina",
        "Medicina General",
        "Médico Veterinario Zootecnista",
        "Medicina Veterinaria y Zootecnia",
        "Mercadotecnia",
        "Mercadotecnia Estratégica",
        "Mercadotecnia y Publicidad en Entornos Digitales",
        "Música",
        "Negocios y Comercio Internacionales",
        "Negocios Internacionales",
        "Negocios y Mercadotecnia",
        "Nutrición",
        "Nutrición Humana",
        "Odontología",
        "Optometría",
        "Pedagogía",
        "Protección Civil",
        "Psicología",
        "Psicología General y Aplicada",
        "Psicología Organizacional",
        "Psicopedagogía",
        "Química",
        "Químico Biólogo Clínico",
        "Químico en Alimentos",
        "Químico Farmacéutico Biotecnólogo",
        "Relaciones Internacionales",
        "Seguridad Pública",
        "Sistemas Computacionales",
        "Sociología",
        "Software y Sistemas Computacionales",
        "Sustentabilidad",
        "Tecnologías de la Información e Innovación Digital",
        "Trabajo Social",
        "Turismo"
    ];
}

/**
 * Obtiene los estados y ciudades disponibles de México
 * @return array Array asociativo con estados como keys y arrays de ciudades como values
 */
function obtenerEstadosYCiudades() {
    return [
        'Aguascalientes' => [
            'Aguascalientes',
            'Calvillo',
            'Jesús María',
            'Rincón de Romos',
            'San Francisco de los Romo'
        ],
        'Baja California' => [
            'Mexicali',
            'Tijuana',
            'Ensenada',
            'Tecate',
            'Rosarito',
            'San Felipe'
        ],
        'Baja California Sur' => [
            'La Paz',
            'Los Cabos',
            'Cabo San Lucas',
            'San José del Cabo',
            'Loreto',
            'Ciudad Constitución'
        ],
        'Campeche' => [
            'San Francisco de Campeche',
            'Ciudad del Carmen',
            'Champotón',
            'Escárcega',
            'Calkiní'
        ],
        'Chiapas' => [
            'Tuxtla Gutiérrez',
            'San Cristóbal de las Casas',
            'Tapachula',
            'Comitán',
            'Palenque',
            'Ocosingo'
        ],
        'Chihuahua' => [
            'Chihuahua',
            'Ciudad Juárez',
            'Cuauhtémoc',
            'Delicias',
            'Parral',
            'Nuevo Casas Grandes'
        ],
        'Ciudad de México' => [
            'Álvaro Obregón',
            'Azcapotzalco',
            'Benito Juárez',
            'Coyoacán',
            'Cuauhtémoc',
            'Gustavo A. Madero',
            'Iztacalco',
            'Iztapalapa',
            'Magdalena Contreras',
            'Miguel Hidalgo',
            'Milpa Alta',
            'Tláhuac',
            'Tlalpan',
            'Venustiano Carranza',
            'Xochimilco'
        ],
        'Coahuila' => [
            'Saltillo',
            'Torreón',
            'Monclova',
            'Piedras Negras',
            'Acuña',
            'Parras'
        ],
        'Colima' => [
            'Colima',
            'Manzanillo',
            'Tecomán',
            'Villa de Álvarez',
            'Armería'
        ],
        'Durango' => [
            'Victoria de Durango',
            'Gómez Palacio',
            'Lerdo',
            'Ciudad Lerdo',
            'Santiago Papasquiaro'
        ],
        'Estado de México' => [
            'Toluca',
            'Ecatepec',
            'Naucalpan',
            'Nezahualcóyotl',
            'Tlalnepantla',
            'Atizapán de Zaragoza',
            'Cuautitlán Izcalli',
            'Tecámac',
            'Texcoco'
        ],
        'Guanajuato' => [
            'Guanajuato',
            'León',
            'Irapuato',
            'Celaya',
            'Salamanca',
            'Silao',
            'San Miguel de Allende'
        ],
        'Guerrero' => [
            'Chilpancingo',
            'Acapulco',
            'Zihuatanejo',
            'Iguala',
            'Taxco',
            'Chilapa'
        ],
        'Hidalgo' => [
            'Pachuca',
            'Tulancingo',
            'Tizayuca',
            'Tula de Allende',
            'Huejutla',
            'Tepeji del Río'
        ],
        'Jalisco' => [
            'Guadalajara',
            'Zapopan',
            'Tlaquepaque',
            'Tonalá',
            'Puerto Vallarta',
            'Tlajomulco',
            'Lagos de Moreno'
        ],
        'Michoacán' => [
            'Morelia',
            'Uruapan',
            'Zamora',
            'Lázaro Cárdenas',
            'Apatzingán',
            'Pátzcuaro'
        ],
        'Morelos' => [
            'Cuernavaca',
            'Jiutepec',
            'Cuautla',
            'Temixco',
            'Yautepec',
            'Emiliano Zapata'
        ],
        'Nayarit' => [
            'Tepic',
            'Bahía de Banderas',
            'Santiago Ixcuintla',
            'Compostela',
            'Tuxpan'
        ],
        'Nuevo León' => [
            'Monterrey',
            'Guadalupe',
            'San Nicolás de los Garza',
            'Apodaca',
            'San Pedro Garza García',
            'Escobedo',
            'Santa Catarina'
        ],
        'Oaxaca' => [
            'Oaxaca de Juárez',
            'Salina Cruz',
            'Tuxtepec',
            'Juchitán',
            'Huajuapan de León',
            'Puerto Escondido'
        ],
        'Puebla' => [
            'Puebla de Zaragoza',
            'Tehuacán',
            'San Martín Texmelucan',
            'Atlixco',
            'Cholula',
            'Huauchinango'
        ],
        'Querétaro' => [
            'Santiago de Querétaro',
            'San Juan del Río',
            'Corregidora',
            'El Marqués',
            'Tequisquiapan',
            'Cadereyta'
        ],
        'Quintana Roo' => [
            'Chetumal',
            'Cancún',
            'Playa del Carmen',
            'Cozumel',
            'Tulum',
            'Solidaridad'
        ],
        'San Luis Potosí' => [
            'San Luis Potosí',
            'Ciudad Valles',
            'Matehuala',
            'Soledad de Graciano Sánchez',
            'Río Verde',
            'Tamazunchale'
        ],
        'Sinaloa' => [
            'Culiacán',
            'Mazatlán',
            'Los Mochis',
            'Guasave',
            'Guamúchil',
            'Navolato'
        ],
        'Sonora' => [
            'Hermosillo',
            'Ciudad Obregón',
            'Nogales',
            'San Luis Río Colorado',
            'Guaymas',
            'Navojoa',
            'Agua Prieta',
            'Caborca',
            'Puerto Peñasco',
            'Empalme'
        ],
        'Tabasco' => [
            'Villahermosa',
            'Cárdenas',
            'Comalcalco',
            'Huimanguillo',
            'Macuspana',
            'Paraíso'
        ],
        'Tamaulipas' => [
            'Ciudad Victoria',
            'Reynosa',
            'Matamoros',
            'Nuevo Laredo',
            'Tampico',
            'Ciudad Madero',
            'Altamira'
        ],
        'Tlaxcala' => [
            'Tlaxcala de Xicohténcatl',
            'Apizaco',
            'Huamantla',
            'San Pablo del Monte',
            'Chiautempan'
        ],
        'Veracruz' => [
            'Xalapa',
            'Veracruz',
            'Coatzacoalcos',
            'Córdoba',
            'Poza Rica',
            'Orizaba',
            'Minatitlán',
            'Tuxpan'
        ],
        'Yucatán' => [
            'Mérida',
            'Valladolid',
            'Tizimín',
            'Progreso',
            'Kanasín',
            'Motul'
        ],
        'Zacatecas' => [
            'Zacatecas',
            'Fresnillo',
            'Guadalupe',
            'Jerez',
            'Río Grande',
            'Sombrerete'
        ]
    ];
}

function obtener_plantilla_confianza() {
    return [
        'titulo' => 'Evaluación de Confianza Laboral',
        'descripcion' => 'Evaluación de 20 reactivos sobre integridad, responsabilidad y lealtad.',
        'preguntas' => [
            1 => [
                'pregunta' => 'Si encuentro dinero en la oficina y nadie lo reclama, yo...',
                'opciones' => [
                    'A' => ['texto' => 'Me lo quedo, es poca cantidad.', 'puntos' => 1],
                    'B' => ['texto' => 'Espero unos días y si nadie pregunta, lo uso.', 'puntos' => 2],
                    'C' => ['texto' => 'Lo entrego a alguien de confianza.', 'puntos' => 4],
                    'D' => ['texto' => 'Lo entrego al área correspondiente o al jefe inmediato.', 'puntos' => 5]
                ]
            ],
            2 => [
                'pregunta' => 'Si cometo un error que nadie ha notado...',
                'opciones' => [
                    'A' => ['texto' => 'Lo dejo pasar, no afecta a nadie.', 'puntos' => 1],
                    'B' => ['texto' => 'Espero a ver si alguien lo nota.', 'puntos' => 2],
                    'C' => ['texto' => 'Lo comento con un compañero.', 'puntos' => 3],
                    'D' => ['texto' => 'Lo informo y busco corregirlo.', 'puntos' => 5]
                ]
            ],
            3 => [
                'pregunta' => 'Un cliente me ofrece un regalo costoso por acelerar un trámite.',
                'opciones' => [
                    'A' => ['texto' => 'Lo acepto, todos lo hacen.', 'puntos' => 1],
                    'B' => ['texto' => 'Lo acepto si no afecta a nadie.', 'puntos' => 2],
                    'C' => ['texto' => 'Lo rechazo sin decir nada.', 'puntos' => 4],
                    'D' => ['texto' => 'Lo rechazo y lo reporto a mi superior.', 'puntos' => 5]
                ]
            ],
            4 => [
                'pregunta' => 'Si mi jefe me pide firmar por él un documento oficial, yo...',
                'opciones' => [
                    'A' => ['texto' => 'Lo hago, confío en él.', 'puntos' => 1],
                    'B' => ['texto' => 'Solo si sé que no hay problema.', 'puntos' => 2],
                    'C' => ['texto' => 'Le explico que no puedo hacerlo.', 'puntos' => 4],
                    'D' => ['texto' => 'Me niego y lo reporto si es necesario.', 'puntos' => 5]
                ]
            ],
            5 => [
                'pregunta' => 'Si un compañero me pide cubrirlo porque llegó tarde...',
                'opciones' => [
                    'A' => ['texto' => 'Lo cubro, no le hace daño a nadie.', 'puntos' => 2],
                    'B' => ['texto' => 'Lo cubro si él hace lo mismo por mí.', 'puntos' => 3],
                    'C' => ['texto' => 'Le digo que lo reporte él mismo.', 'puntos' => 4],
                    'D' => ['texto' => 'No lo cubro, no es correcto.', 'puntos' => 5]
                ]
            ],
            6 => [
                'pregunta' => 'Cuando tengo varias tareas pendientes, suelo...',
                'opciones' => [
                    'A' => ['texto' => 'Hacer solo las más fáciles.', 'puntos' => 2],
                    'B' => ['texto' => 'Pedir ayuda o priorizar.', 'puntos' => 4],
                    'C' => ['texto' => 'Esperar indicaciones.', 'puntos' => 3],
                    'D' => ['texto' => 'Organizarme para cumplir todas.', 'puntos' => 5]
                ]
            ],
            7 => [
                'pregunta' => 'Si me retraso por causas ajenas, yo...',
                'opciones' => [
                    'A' => ['texto' => 'No digo nada, pasa seguido.', 'puntos' => 1],
                    'B' => ['texto' => 'Aviso cuando me preguntan.', 'puntos' => 3],
                    'C' => ['texto' => 'Informo y ofrezco reponer el tiempo.', 'puntos' => 5],
                    'D' => ['texto' => 'Invento una excusa.', 'puntos' => 2]
                ]
            ],
            8 => [
                'pregunta' => 'Si veo que un compañero incumple las normas...',
                'opciones' => [
                    'A' => ['texto' => 'No me meto.', 'puntos' => 1],
                    'B' => ['texto' => 'Le comento que puede meterse en problemas.', 'puntos' => 4],
                    'C' => ['texto' => 'Lo reporto de inmediato.', 'puntos' => 5],
                    'D' => ['texto' => 'Lo comento con otros compañeros.', 'puntos' => 2]
                ]
            ],
            9 => [
                'pregunta' => 'Si me piden algo que no entiendo bien...',
                'opciones' => [
                    'A' => ['texto' => 'Lo hago igual para no quedar mal.', 'puntos' => 1],
                    'B' => ['texto' => 'Pregunto para asegurarme.', 'puntos' => 5],
                    'C' => ['texto' => 'Pido a otro que me ayude.', 'puntos' => 3],
                    'D' => ['texto' => 'Lo intento y veo qué pasa.', 'puntos' => 2]
                ]
            ],
            10 => [
                'pregunta' => 'Si una norma me parece poco útil...',
                'opciones' => [
                    'A' => ['texto' => 'No la sigo.', 'puntos' => 1],
                    'B' => ['texto' => 'La sigo solo si me conviene.', 'puntos' => 2],
                    'C' => ['texto' => 'La sigo igual, es parte del trabajo.', 'puntos' => 4],
                    'D' => ['texto' => 'La sigo y, si es necesario, propongo mejorarla.', 'puntos' => 5]
                ]
            ],
            11 => [
                'pregunta' => 'Si un amigo me pide información de la empresa, yo...',
                'opciones' => [
                    'A' => ['texto' => 'Se la doy, si no es algo grave.', 'puntos' => 1],
                    'B' => ['texto' => 'Le doy solo parte.', 'puntos' => 2],
                    'C' => ['texto' => 'Le digo que no puedo compartir eso.', 'puntos' => 5],
                    'D' => ['texto' => 'Le explico que es información reservada.', 'puntos' => 4]
                ]
            ],
            12 => [
                'pregunta' => 'Si escucho rumores negativos sobre mi empresa...',
                'opciones' => [
                    'A' => ['texto' => 'Los repito para confirmar.', 'puntos' => 1],
                    'B' => ['texto' => 'Los ignoro y sigo trabajando.', 'puntos' => 4],
                    'C' => ['texto' => 'Los desmiento si sé que son falsos.', 'puntos' => 5],
                    'D' => ['texto' => 'Solo los escucho, sin opinar.', 'puntos' => 3]
                ]
            ],
            13 => [
                'pregunta' => 'Si tengo acceso a datos confidenciales...',
                'opciones' => [
                    'A' => ['texto' => 'Los guardo sin compartirlos.', 'puntos' => 5],
                    'B' => ['texto' => 'A veces los comento si son inofensivos.', 'puntos' => 3],
                    'C' => ['texto' => 'Los comparto con personas de confianza.', 'puntos' => 2],
                    'D' => ['texto' => 'No les doy mucha importancia.', 'puntos' => 1]
                ]
            ],
            14 => [
                'pregunta' => 'Si la empresa enfrenta un problema público...',
                'opciones' => [
                    'A' => ['texto' => 'Evito hablar del tema.', 'puntos' => 3],
                    'B' => ['texto' => 'Defiendo su reputación si tengo información.', 'puntos' => 5],
                    'C' => ['texto' => 'Comento mis opiniones libremente.', 'puntos' => 2],
                    'D' => ['texto' => 'Critico las decisiones, aunque sean internas.', 'puntos' => 1]
                ]
            ],
            15 => [
                'pregunta' => 'Si sé que un compañero roba tiempo o materiales...',
                'opciones' => [
                    'A' => ['texto' => 'No me meto, no es mi asunto.', 'puntos' => 1],
                    'B' => ['texto' => 'Le advierto que puede perjudicarse.', 'puntos' => 4],
                    'C' => ['texto' => 'Lo reporto al área correspondiente.', 'puntos' => 5],
                    'D' => ['texto' => 'Solo lo comento con alguien más.', 'puntos' => 2]
                ]
            ],
            16 => [
                'pregunta' => 'Cuando me enojo en el trabajo...',
                'opciones' => [
                    'A' => ['texto' => 'Lo demuestro abiertamente.', 'puntos' => 1],
                    'B' => ['texto' => 'Me retiro un momento para calmarme.', 'puntos' => 5],
                    'C' => ['texto' => 'Lo comento con otros compañeros.', 'puntos' => 2],
                    'D' => ['texto' => 'Intento disimularlo.', 'puntos' => 3]
                ]
            ],
            17 => [
                'pregunta' => 'Si me critican injustamente...',
                'opciones' => [
                    'A' => ['texto' => 'Me defiendo de inmediato.', 'puntos' => 2],
                    'B' => ['texto' => 'Escucho y respondo con calma.', 'puntos' => 5],
                    'C' => ['texto' => 'Ignoro los comentarios.', 'puntos' => 4],
                    'D' => ['texto' => 'Me enojo y pierdo el control.', 'puntos' => 1]
                ]
            ],
            18 => [
                'pregunta' => 'Cuando hay cambios en la empresa...',
                'opciones' => [
                    'A' => ['texto' => 'Me cuesta adaptarme.', 'puntos' => 2],
                    'B' => ['texto' => 'Los acepto si no me afectan.', 'puntos' => 3],
                    'C' => ['texto' => 'Me adapto con disposición.', 'puntos' => 5],
                    'D' => ['texto' => 'Los critico si no los entiendo.', 'puntos' => 1]
                ]
            ],
            19 => [
                'pregunta' => 'Si un superior no cumple las normas...',
                'opciones' => [
                    'A' => ['texto' => 'Lo imito, es el ejemplo.', 'puntos' => 1],
                    'B' => ['texto' => 'Lo respeto, pero mantengo mis valores.', 'puntos' => 5],
                    'C' => ['texto' => 'Lo comento con compañeros.', 'puntos' => 2],
                    'D' => ['texto' => 'Lo ignoro.', 'puntos' => 3]
                ]
            ],
            20 => [
                'pregunta' => 'Me considero una persona confiable para manejar información sensible.',
                'opciones' => [
                    'A' => ['texto' => 'No mucho.', 'puntos' => 1],
                    'B' => ['texto' => 'Depende de la situación.', 'puntos' => 3],
                    'C' => ['texto' => 'Sí, la mayoría de las veces.', 'puntos' => 4],
                    'D' => ['texto' => 'Totalmente.', 'puntos' => 5]
                ]
            ]
        ]
    ];
}

function obtener_plantilla_psicometrico() {
    return [
        'titulo' => 'Evaluación Psicométrica de Habilidades Cognitivas v3',
        'descripcion' => '20 preguntas de habilidades cognitivas y razonamiento (Lógico, Verbal, Numérico, Abstracto).',
        'preguntas' => [
            1 => [
                'pregunta' => 'Si todos los ingenieros son analíticos y algunos analíticos son creativos, ¿se puede afirmar que algunos ingenieros son creativos?',
                'opciones' => [
                    'A' => 'Sí',
                    'B' => 'No',
                    'C' => 'Solo si todos los analíticos lo son',
                    'D' => 'No se puede determinar.'
                ],
                'respuesta_correcta' => 'D'
            ],
            2 => [
                'pregunta' => 'Serie: 3-6-12-24',
                'opciones' => [
                    'A' => '36',
                    'B' => '46',
                    'C' => '48',
                    'D' => '60'
                ],
                'respuesta_correcta' => 'C'
            ],
            3 => [
                'pregunta' => 'Ana es mayor que Luis. Luis es mayor que Pedro. ¿Quién es el menor?',
                'opciones' => [
                    'A' => 'Ana',
                    'B' => 'Luis',
                    'C' => 'Pedro',
                    'D' => 'No se puede saber.'
                ],
                'respuesta_correcta' => 'C'
            ],
            4 => [
                'pregunta' => 'En una caja hay 5 pelotas rojas, 3 verdes y 2 azules. ¿Cuál es la probabilidad de sacar una verde?',
                'opciones' => [
                    'A' => '1/5',
                    'B' => '3/10',
                    'C' => '1/2',
                    'D' => '2/10'
                ],
                'respuesta_correcta' => 'B'
            ],
            5 => [
                'pregunta' => 'Si dos secretarios pueden archivar 600 documentos en 3 horas, ¿cuántos archivarán tres secretarios en el mismo tiempo al mismo ritmo?',
                'opciones' => [
                    'A' => '600',
                    'B' => '800',
                    'C' => '900',
                    'D' => '1,200'
                ],
                'respuesta_correcta' => 'C'
            ],
            6 => [
                'pregunta' => '"Honestidad" es a "corrupción" como:',
                'opciones' => [
                    'A' => 'Verdad es a mentira',
                    'B' => 'Cielo es a nube',
                    'C' => 'Orden es a disciplina',
                    'D' => 'Amor es a afecto'
                ],
                'respuesta_correcta' => 'A'
            ],
            7 => [
                'pregunta' => 'Si alguien actúa con prudencia, significa que:',
                'opciones' => [
                    'A' => 'Es impulsivo',
                    'B' => 'Es reservado y cuidadoso',
                    'C' => 'Es ambicioso',
                    'D' => 'Es indeciso'
                ],
                'respuesta_correcta' => 'B'
            ],
            8 => [
                'pregunta' => 'Todos los empleados deben llegar antes de las 8:00 am. Luis llegó a las 7:50 am. ¿Qué se puede concluir?',
                'opciones' => [
                    'A' => 'Luis incumplió la norma.',
                    'B' => 'Luis llegó a tiempo.',
                    'C' => 'Luis fue sancionado.',
                    'D' => 'No hay información suficiente.'
                ],
                'respuesta_correcta' => 'B'
            ],
            9 => [
                'pregunta' => '¿Cuál de las siguientes palabras no pertenece al grupo?',
                'opciones' => [
                    'A' => 'Tristeza',
                    'B' => 'Alegría',
                    'C' => 'Enojo',
                    'D' => 'Casa'
                ],
                'respuesta_correcta' => 'D'
            ],
            10 => [
                'pregunta' => "'Pluma' es a 'escribir' como 'pincel' es a:",
                'opciones' => [
                    'A' => 'Pintar',
                    'B' => 'Dibujar',
                    'C' => 'Crear',
                    'D' => 'Trazar'
                ],
                'respuesta_correcta' => 'A'
            ],
            11 => [
                'pregunta' => '15 + 8 × 2 = ?',
                'opciones' => [
                    'A' => '46',
                    'B' => '31',
                    'C' => '23',
                    'D' => '26'
                ],
                'respuesta_correcta' => 'B'
            ],
            12 => [
                'pregunta' => 'Si una camisa cuesta $240 y tiene 20% de descuento, ¿cuál es el precio final?',
                'opciones' => [
                    'A' => '$180',
                    'B' => '$192',
                    'C' => '$200',
                    'D' => '$220'
                ],
                'respuesta_correcta' => 'B'
            ],
            13 => [
                'pregunta' => 'Si una persona ahorra $500 mensuales, ¿cuánto tendrá al cabo de un año?',
                'opciones' => [
                    'A' => '$6,000',
                    'B' => '$5,500',
                    'C' => '$5,000',
                    'D' => '$6,500'
                ],
                'respuesta_correcta' => 'A'
            ],
            14 => [
                'pregunta' => '¿Cuál número completa la secuencia? 4-8-16-32-',
                'opciones' => [
                    'A' => '48',
                    'B' => '56',
                    'C' => '64',
                    'D' => '60'
                ],
                'respuesta_correcta' => 'C'
            ],
            15 => [
                'pregunta' => 'Un grupo de trabajo tiene 8 hombres y 4 mujeres. ¿Qué porcentaje son mujeres?',
                'opciones' => [
                    'A' => '25%',
                    'B' => '33%',
                    'C' => '40%',
                    'D' => '50%'
                ],
                'respuesta_correcta' => 'B'
            ],
            16 => [
                'pregunta' => 'Si un cubo tiene una cara roja y la cara opuesta es azul, ¿cuántas caras no son ni rojas ni azules?',
                'opciones' => [
                    'A' => '2',
                    'B' => '4',
                    'C' => '3',
                    'D' => '5'
                ],
                'respuesta_correcta' => 'B'
            ],
            17 => [
                'pregunta' => 'Observa la secuencia: A) B) C) ¿Cuál sigue?',
                'opciones' => [
                    'A' => 'A)',
                    'B' => 'B)',
                    'C' => 'C)',
                    'D' => 'D) No se puede determinar'
                ],
                'respuesta_correcta' => null
            ],
            18 => [
                'pregunta' => 'Si una figura tiene 5 lados, se llama:',
                'opciones' => [
                    'A' => 'Hexágono',
                    'B' => 'Pentágono',
                    'C' => 'Cuadrado',
                    'D' => 'Trapecio'
                ],
                'respuesta_correcta' => 'B'
            ],
            19 => [
                'pregunta' => 'En una matriz 3x3, hay 8 cuadros ocupados y uno vacío. ¿Qué figura falta para completar el patrón?',
                'opciones' => [
                    'A' => 'La que repite la posición opuesta',
                    'B' => 'Cualquiera',
                    'C' => 'La central',
                    'D' => 'La más grande'
                ],
                'respuesta_correcta' => null
            ],
            20 => [
                'pregunta' => 'Si un mapa está a escala 1:1000, ¿qué representa 1 cm?',
                'opciones' => [
                    'A' => '1 metro',
                    'B' => '10 metros',
                    'C' => '100 metros',
                    'D' => '1000 metros'
                ],
                'respuesta_correcta' => 'B'
            ]
        ]
    ];
}

function interpretar_resultado_confianza($puntaje_total) {
    if ($puntaje_total >= 90) {
        return 'Excelente integridad - Alta ética y confiabilidad.';
    } elseif ($puntaje_total >= 75) {
        return 'Alta confiabilidad - Responsable y congruente.';
    } elseif ($puntaje_total >= 60) {
        return 'Confiabilidad media - Cumple, pero con flexibilidad ética.';
    } elseif ($puntaje_total >= 45) {
        return 'Riesgo ético moderado - Requiere supervisión cercana.';
    } else {
        return 'Riesgo alto - Conductas poco éticas o deshonestas.';
    }
}

function interpretar_resultado_psicometrico($puntaje_total) {
    if ($puntaje_total >= 17) {
        return 'Muy alto';
    } elseif ($puntaje_total >= 13) {
        return 'Alto';
    } elseif ($puntaje_total >= 9) {
        return 'Medio';
    } elseif ($puntaje_total >= 5) {
        return 'Bajo';
    } else {
        return 'Muy bajo';
    }
}
?>
<?php
/**
 * Configuración de Rendimiento para Ecosistema VIDA UG
 * Optimizaciones específicas para MySQL y PHP
 */

// Configuración de PHP para mejor rendimiento
ini_set('memory_limit', '256M');
ini_set('max_execution_time', 30);
ini_set('opcache.enable', 1);
ini_set('opcache.memory_consumption', 128);
ini_set('opcache.max_accelerated_files', 4000);
ini_set('opcache.revalidate_freq', 60);

// Configuración de conexión MySQL optimizada
class OptimizedDatabase {
    private static $instance = null;
    private $connection;
    
    private function __construct() {
        $this->connect();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function connect() {
        $host = 'localhost';
        $username = 'root';
        $password = '';
        $database = 'ecosistema_vida_ug';
        
        // Opciones de conexión optimizadas
        $options = [
            MYSQLI_OPT_CONNECT_TIMEOUT => 5,
            MYSQLI_INIT_COMMAND => "SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'",
        ];
        
        $this->connection = new mysqli($host, $username, $password, $database);
        
        if ($this->connection->connect_error) {
            throw new Exception('Error de conexión: ' . $this->connection->connect_error);
        }
        
        // Configuraciones de rendimiento
        $this->connection->set_charset('utf8mb4');
        $this->connection->query("SET SESSION query_cache_type = ON");
        $this->connection->query("SET SESSION query_cache_size = 16777216"); // 16MB
        $this->connection->query("SET SESSION innodb_buffer_pool_size = 134217728"); // 128MB
        $this->connection->query("SET SESSION max_connections = 100");
        $this->connection->query("SET SESSION wait_timeout = 600");
        $this->connection->query("SET SESSION interactive_timeout = 600");
    }
    
    public function getConnection() {
        // Verificar si la conexión sigue activa
        if (!$this->connection->ping()) {
            $this->connect();
        }
        return $this->connection;
    }
    
    public function prepare($query) {
        return $this->connection->prepare($query);
    }
    
    public function query($query) {
        return $this->connection->query($query);
    }
    
    public function escape_string($string) {
        return $this->connection->real_escape_string($string);
    }
    
    public function insert_id() {
        return $this->connection->insert_id;
    }
    
    public function affected_rows() {
        return $this->connection->affected_rows;
    }
}

// Funciones de utilidad para consultas optimizadas
function executeOptimizedQuery($query, $params = [], $types = '') {
    $db = OptimizedDatabase::getInstance();
    $stmt = $db->prepare($query);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    return $stmt->get_result();
}

function getCachedQuery($cache_key, $query, $params = [], $types = '', $ttl = 300) {
    require_once 'cache_config.php';
    
    // Intentar obtener del caché
    $result = cache_get($cache_key);
    if ($result !== null) {
        return $result;
    }
    
    // Ejecutar consulta si no está en caché
    $db_result = executeOptimizedQuery($query, $params, $types);
    $data = $db_result ? $db_result->fetch_all(MYSQLI_ASSOC) : [];
    
    // Guardar en caché
    cache_set($cache_key, $data, $ttl);
    
    return $data;
}

// Configuración de límites por defecto para consultas
define('DEFAULT_LIMIT_NOTIFICACIONES', 20);
define('DEFAULT_LIMIT_RESERVACIONES', 50);
define('DEFAULT_LIMIT_HORARIOS', 100);
define('DEFAULT_LIMIT_ESPACIOS', 50);

// Configuración de timeouts
define('DB_TIMEOUT', 5);
define('QUERY_TIMEOUT', 10);
define('SESSION_TIMEOUT', 1800); // 30 minutos

// Configuración de compresión
if (extension_loaded('zlib') && !ob_get_level()) {
    ob_start('ob_gzhandler');
}

// Headers de rendimiento
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');

// Configuración de sesiones optimizada
ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);
ini_set('session.cookie_lifetime', SESSION_TIMEOUT);
ini_set('session.gc_probability', 1);
ini_set('session.gc_divisor', 100);
?>
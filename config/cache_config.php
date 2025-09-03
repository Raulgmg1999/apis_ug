<?php
/**
 * Configuración de Caché para Optimización de Rendimiento
 * Ecosistema VIDA UG
 */

// Configuración de caché simple usando archivos
class SimpleCache {
    private $cache_dir;
    private $default_ttl = 300; // 5 minutos por defecto
    
    public function __construct($cache_dir = null) {
        $this->cache_dir = $cache_dir ?: __DIR__ . '/../cache/';
        if (!is_dir($this->cache_dir)) {
            mkdir($this->cache_dir, 0755, true);
        }
    }
    
    public function get($key) {
        $file = $this->cache_dir . md5($key) . '.cache';
        
        if (!file_exists($file)) {
            return null;
        }
        
        $data = unserialize(file_get_contents($file));
        
        if ($data['expires'] < time()) {
            unlink($file);
            return null;
        }
        
        return $data['value'];
    }
    
    public function set($key, $value, $ttl = null) {
        $ttl = $ttl ?: $this->default_ttl;
        $file = $this->cache_dir . md5($key) . '.cache';
        
        $data = [
            'value' => $value,
            'expires' => time() + $ttl
        ];
        
        return file_put_contents($file, serialize($data)) !== false;
    }
    
    public function delete($key) {
        $file = $this->cache_dir . md5($key) . '.cache';
        
        if (file_exists($file)) {
            return unlink($file);
        }
        
        return true;
    }
    
    public function clear() {
        $files = glob($this->cache_dir . '*.cache');
        foreach ($files as $file) {
            unlink($file);
        }
        return true;
    }
}

// Instancia global de caché
$cache = new SimpleCache();

// Funciones helper para caché
function cache_get($key) {
    global $cache;
    return $cache->get($key);
}

function cache_set($key, $value, $ttl = 300) {
    global $cache;
    return $cache->set($key, $value, $ttl);
}

function cache_delete($key) {
    global $cache;
    return $cache->delete($key);
}

function cache_clear() {
    global $cache;
    return $cache->clear();
}

// Configuración de caché para consultas específicas
define('CACHE_ESPACIOS_TTL', 600); // 10 minutos
define('CACHE_HORARIOS_TTL', 300); // 5 minutos
define('CACHE_NOTIFICACIONES_TTL', 60); // 1 minuto
define('CACHE_RESERVACIONES_TTL', 120); // 2 minutos
?>
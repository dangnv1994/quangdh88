<?php
/**
 * GeoIP Performance Monitor
 * 
 * Monitors and compares performance between fallback and native modes
 * Provides metrics and benchmarks for admin dashboard
 *
 * @package AffiliateHub
 * @subpackage Modules
 */

namespace Frumbik\AffiliateHub\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GeoIPPerformanceMonitor {
    
    private $metrics_option = 'frumbik_geoip_performance_metrics';
    private $benchmark_ips = array('8.8.8.8', '1.1.1.1', '208.67.222.222', '76.76.19.19');
    private $geo_module;
    
    /**
     * Constructor - inject GeoLocation module
     */
    public function __construct($geo_module = null) {
        $this->geo_module = $geo_module;
    }
    
    /**
     * Record lookup performance
     */
    public function record_lookup($ip_address, $mode, $response_time_ms, $provider = 'unknown') {
        $metrics = \get_option($this->metrics_option, array(
            'total_lookups' => 0,
            'fallback_lookups' => 0,
            'native_lookups' => 0,
            'fallback_avg_time' => 0,
            'native_avg_time' => 0,
            'recent_lookups' => array()
        ));
        
        // Update counters
        $metrics['total_lookups']++;
        if ($mode === 'fallback') {
            $metrics['fallback_lookups']++;
            $metrics['fallback_avg_time'] = $this->update_average(
                $metrics['fallback_avg_time'], 
                $metrics['fallback_lookups'], 
                $response_time_ms
            );
        } else {
            $metrics['native_lookups']++;
            $metrics['native_avg_time'] = $this->update_average(
                $metrics['native_avg_time'], 
                $metrics['native_lookups'], 
                $response_time_ms
            );
        }
        
        // Store recent lookup (keep last 100)
        $metrics['recent_lookups'][] = array(
            'ip' => $this->anonymize_ip($ip_address),
            'mode' => $mode,
            'time_ms' => $response_time_ms,
            'provider' => $provider,
            'timestamp' => time()
        );
        
        // Keep only last 100 lookups
        if (count($metrics['recent_lookups']) > 100) {
            $metrics['recent_lookups'] = array_slice($metrics['recent_lookups'], -100);
        }
        
        \update_option($this->metrics_option, $metrics);
    }
    
    /**
     * Get performance metrics
     */
    public function get_metrics() {
        $metrics = \get_option($this->metrics_option, array(
            'total_lookups' => 0,
            'fallback_lookups' => 0,
            'native_lookups' => 0,
            'fallback_avg_time' => 0,
            'native_avg_time' => 0,
            'recent_lookups' => array()
        ));
        
        // Calculate performance improvement
        $improvement = 0;
        if ($metrics['fallback_avg_time'] > 0 && $metrics['native_avg_time'] > 0) {
            $improvement = (($metrics['fallback_avg_time'] - $metrics['native_avg_time']) / $metrics['fallback_avg_time']) * 100;
        }
        
        $metrics['performance_improvement'] = round($improvement, 1);
        $metrics['last_updated'] = time();
        
        return $metrics;
    }
    
    /**
     * Run benchmark test
     */
    public function run_benchmark($mode = 'both') {
        $results = array(
            'fallback' => array(),
            'native' => array(),
            'timestamp' => time()
        );
        
        foreach ($this->benchmark_ips as $ip) {
            if ($mode === 'fallback' || $mode === 'both') {
                $results['fallback'][$ip] = $this->benchmark_lookup($ip, 'fallback');
            }
            
            if ($mode === 'native' || $mode === 'both') {
                $results['native'][$ip] = $this->benchmark_lookup($ip, 'native');
            }
            
            // Small delay between tests
            usleep(100000); // 0.1 second
        }
        
        // Calculate averages
        $results['fallback_avg'] = $this->calculate_average($results['fallback']);
        $results['native_avg'] = $this->calculate_average($results['native']);
        
        if ($results['fallback_avg'] > 0 && $results['native_avg'] > 0) {
            $results['improvement'] = round((($results['fallback_avg'] - $results['native_avg']) / $results['fallback_avg']) * 100, 1);
        } else {
            $results['improvement'] = 0;
        }
        
        // Format results for frontend display  
        $formatted_results = array(
            'methods' => array(
                'fallback' => array(
                    'name' => 'fallback',
                    'average_time' => $results['fallback_avg'],
                    'status' => $results['fallback_avg'] > 0 ? 'success' : 'error',
                    'success' => $results['fallback_avg'] > 0
                ),
                'native' => array(
                    'name' => 'native',
                    'average_time' => $results['native_avg'],
                    'status' => $results['native_avg'] > 0 ? 'success' : 'error',
                    'success' => $results['native_avg'] > 0
                )
            ),
            'improvement' => $results['improvement'],
            'timestamp' => $results['timestamp'],
            'raw_results' => $results // For debugging
        );
        
        // Store benchmark results
        \update_option('frumbik_geoip_last_benchmark', $formatted_results);
        
        return $formatted_results;
    }
    
    /**
     * Benchmark single lookup
     */
    private function benchmark_lookup($ip_address, $mode) {
        $start_time = microtime(true);
        
        try {
            if ($mode === 'fallback') {
                $this->test_fallback_lookup($ip_address);
            } else {
                $this->test_native_lookup($ip_address);
            }
            
            $end_time = microtime(true);
            $response_time = ($end_time - $start_time) * 1000; // Convert to ms
            
            return array(
                'success' => true,
                'time_ms' => round($response_time, 2),
                'error' => null
            );
            
        } catch (\Error $e) {
            $end_time = microtime(true);
            $response_time = ($end_time - $start_time) * 1000;
            
            return array(
                'success' => false,
                'time_ms' => round($response_time, 2),
                'error' => 'System error: ' . $e->getMessage()
            );
        } catch (\Exception $e) {
            $end_time = microtime(true);
            $response_time = ($end_time - $start_time) * 1000;
            
            return array(
                'success' => false,
                'time_ms' => round($response_time, 2),
                'error' => $e->getMessage()
            );
        }
    }
    
    /**
     * Test fallback lookup - direct API call without caching
     */
    private function test_fallback_lookup($ip_address) {
        if (!$this->geo_module) {
            throw new \Exception('GeoLocation module not available');
        }

        // Only run external API calls when geolocation is enabled by the site admin.
        if ( ! \get_option( 'frumbik_enable_geolocation', '0' ) ) {
            throw new \Exception('Geolocation is disabled — enable it in Settings to run this benchmark');
        }

        // Use direct API call - pick the fastest/most reliable provider
        $providers = array(
            'ip_api' => 'https://ip-api.com/json/{ip}?fields=status,country,countryCode,city,lat,lon',
            'ipapi_co' => 'https://ipapi.co/{ip}/json/',
            'ipinfo_io' => 'https://ipinfo.io/{ip}/json'
        );
        
        // Try ip-api.com first as it's usually fastest
        $url = str_replace('{ip}', $ip_address, $providers['ip_api']);
        
        $response = \wp_remote_get($url, array(
            'timeout' => 5,
            'user-agent' => 'AffiliateHub-Benchmark/1.0'
        ));
        
        if (\is_wp_error($response)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not HTML output
            throw new \Exception('API request failed: ' . $response->get_error_message());
        }
        
        $body = \wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (!$data || !isset($data['country'])) {
            throw new \Exception('API returned invalid data');
        }
        
        // Success - this validates the API call worked
    }
    
    /**
     * Test native lookup - direct MaxMind database access
     */
    private function test_native_lookup($ip_address) {
        if (!$this->geo_module) {
            throw new \Exception('GeoLocation module not available');
        }
        
        // Check if MaxMind database is available
        $maxmind_manager = $this->geo_module->get_maxmind_manager();
        if (!$maxmind_manager || !$maxmind_manager->is_database_available()) {
            throw new \Exception('MaxMind database not available - please download database first');
        }
        
        // Check if native GeoIP2 library is available - load autoloader first
        $auto_installer = $this->geo_module->get_auto_installer();
        if ($auto_installer) {
            $auto_installer->load_autoloader();
        }
        
        if (!class_exists('GeoIp2\\Database\\Reader')) {
            throw new \Exception('Native GeoIP2 library not installed - click "Install Native GeoIP2" first');
        }
        
        $db_path = $maxmind_manager->get_database_path();
        if (!file_exists($db_path)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not HTML output
            throw new \Exception('MaxMind database file not found: ' . $db_path);
        }
        
        // Direct database access - no caching, no fallbacks
        try {
            $reader = new \GeoIp2\Database\Reader($db_path);
            $record = $reader->city($ip_address);
            
            // Validate we got valid data
            if (!$record->country->name && !$record->country->isoCode) {
                throw new \Exception('MaxMind returned empty result for IP: ' . $ip_address);
            }
            
            // Success - this validates the database lookup worked
            
        } catch (\Error $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not HTML output
            throw new \Exception('MaxMind class loading error: ' . $e->getMessage());
        } catch (\GeoIp2\Exception\AddressNotFoundException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not HTML output
            throw new \Exception('IP address not found in MaxMind database: ' . $ip_address);
        } catch (\Exception $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not HTML output
            throw new \Exception('MaxMind lookup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Calculate average response time
     */
    private function calculate_average($results) {
        $times = array();
        foreach ($results as $result) {
            if (is_array($result) && isset($result['time_ms'])) {
                $times[] = $result['time_ms'];
            }
        }
        
        return empty($times) ? 0 : round(array_sum($times) / count($times), 2);
    }
    
    /**
     * Update running average
     */
    private function update_average($current_avg, $count, $new_value) {
        if ($count <= 1) {
            return $new_value;
        }
        
        return (($current_avg * ($count - 1)) + $new_value) / $count;
    }
    
    /**
     * Anonymize IP address for privacy
     */
    private function anonymize_ip($ip) {
        // Remove last octet for IPv4, last 4 groups for IPv6
        if (strpos($ip, ':') === false) {
            // IPv4
            $parts = explode('.', $ip);
            if (count($parts) === 4) {
                $parts[3] = 'xxx';
                return implode('.', $parts);
            }
        } else {
            // IPv6 - simplified anonymization
            $parts = explode(':', $ip);
            if (count($parts) > 4) {
                return implode(':', array_slice($parts, 0, 4)) . ':xxxx:xxxx:xxxx:xxxx';
            }
        }
        
        return 'xxx.xxx.xxx.xxx'; // Fallback
    }
    
    /**
     * Reset all metrics
     */
    public function reset_metrics() {
        \delete_option($this->metrics_option);
        \delete_option('frumbik_geoip_last_benchmark');
        
        return array(
            'success' => true,
            'message' => \__('Performance metrics reset successfully', 'frumbik-affiliate-hub')
        );
    }
    
    /**
     * Get performance summary for dashboard
     */
    public function get_performance_summary() {
        $metrics = $this->get_metrics();
        $last_benchmark = \get_option('frumbik_geoip_last_benchmark', array());
        
        $summary = array(
            'total_lookups' => $metrics['total_lookups'],
            'fallback_avg_time' => $metrics['fallback_avg_time'],
            'native_avg_time' => $metrics['native_avg_time'],
            'performance_improvement' => $metrics['performance_improvement'],
            'last_benchmark' => $last_benchmark,
            'recommendation' => $this->get_performance_recommendation($metrics)
        );
        
        return $summary;
    }
    
    /**
     * Get performance recommendation
     */
    private function get_performance_recommendation($metrics) {
        if ($metrics['native_lookups'] > 0 && $metrics['fallback_lookups'] > 0) {
            if ($metrics['performance_improvement'] > 80) {
                return array(
                    'type' => 'excellent',
                    'message' => \__('Excellent! Native mode is significantly faster than fallback.', 'frumbik-affiliate-hub')
                );
            } elseif ($metrics['performance_improvement'] > 50) {
                return array(
                    'type' => 'good',
                    'message' => \__('Good performance improvement with native mode.', 'frumbik-affiliate-hub')
                );
            } else {
                return array(
                    'type' => 'marginal',
                    'message' => \__('Marginal improvement. Check database and server configuration.', 'frumbik-affiliate-hub')
                );
            }
        } elseif ($metrics['fallback_lookups'] > 0) {
            return array(
                'type' => 'install_native',
                'message' => \__('Install native GeoIP2 for up to 90% performance improvement.', 'frumbik-affiliate-hub')
            );
        }
        
        return array(
            'type' => 'no_data',
            'message' => \__('Insufficient data for performance recommendation.', 'frumbik-affiliate-hub')
        );
    }
}

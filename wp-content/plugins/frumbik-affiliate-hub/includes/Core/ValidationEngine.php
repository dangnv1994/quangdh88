<?php
/**
 * Validation Engine
 *
 * Comprehensive data validation system
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.0.0
 */

namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Logger;

/**
 * ValidationEngine class - Data validation and sanitization
 */
class ValidationEngine {
    
    /**
     * Validation rules registry
     */
    private static $rules = [];
    
    /**
     * Custom validators
     */
    private static $validators = [];
    
    /**
     * Initialize default rules
     */
    public static function init() {
        self::register_default_rules();
        self::register_default_validators();
    }
    
    /**
     * Validate data against schema
     *
     * @param array $data Data to validate
     * @param array $schema Validation schema
     * @param array $options Validation options
     * @return ValidationResult
     */
    public static function validate(array $data, array $schema, array $options = []) {
        $start_time = microtime(true);
        $errors = [];
        $warnings = [];
        $sanitized = [];
        
        $options = array_merge([
            'strict' => true,
            'stop_on_first_error' => false,
            'sanitize' => true,
            'required_by_default' => false,
        ], $options);
        
        Logger::debug('Validation started', [
            'data_keys' => array_keys($data),
            'schema_fields' => array_keys($schema),
            'options' => $options,
        ]);
        
        foreach ($schema as $field => $rules) {
            try {
                $result = self::validate_field($field, $data[$field] ?? null, $rules, $options);
                
                if ($result['errors']) {
                    $errors[$field] = $result['errors'];
                    
                    if ($options['stop_on_first_error']) {
                        break;
                    }
                }
                
                if ($result['warnings']) {
                    $warnings[$field] = $result['warnings'];
                }
                
                if ($options['sanitize'] && isset($result['sanitized'])) {
                    $sanitized[$field] = $result['sanitized'];
                }
                
            } catch (\Exception $e) {
                $errors[$field] = ['validation_error' => $e->getMessage()];
                
                Logger::error('Field validation exception', [
                    'field' => $field,
                    'error' => $e->getMessage(),
                ]);
                
                if ($options['stop_on_first_error']) {
                    break;
                }
            }
        }
        
        // Check for unexpected fields in strict mode
        if ($options['strict']) {
            $unexpected = array_diff(array_keys($data), array_keys($schema));
            if ($unexpected) {
                $warnings['_unexpected_fields'] = $unexpected;
            }
        }
        
        $execution_time = (microtime(true) - $start_time) * 1000;
        $is_valid = empty($errors);
        
        Logger::debug('Validation completed', [
            'valid' => $is_valid,
            'errors_count' => count($errors),
            'warnings_count' => count($warnings),
            'execution_time' => $execution_time,
        ]);
        
        return new ValidationResult([
            'valid' => $is_valid,
            'errors' => $errors,
            'warnings' => $warnings,
            'sanitized' => $sanitized,
            'execution_time' => $execution_time,
        ]);
    }
    
    /**
     * Validate single field
     *
     * @param string $field Field name
     * @param mixed $value Field value
     * @param array $rules Validation rules
     * @param array $options Options
     * @return array
     */
    private static function validate_field($field, $value, $rules, $options) {
        $errors = [];
        $warnings = [];
        $sanitized = $value;
        
        // Normalize rules
        if (is_string($rules)) {
            $rules = ['type' => $rules];
        }
        
        // Check required
        $is_required = $rules['required'] ?? $options['required_by_default'];
        $is_empty = self::is_empty_value($value);
        
        if ($is_required && $is_empty) {
            $errors[] = 'Field is required';
            return compact('errors', 'warnings', 'sanitized');
        }
        
        // Skip further validation if empty and not required
        if ($is_empty && !$is_required) {
            return compact('errors', 'warnings', 'sanitized');
        }
        
        // Type validation
        if (isset($rules['type'])) {
            $type_result = self::validate_type($value, $rules['type']);
            if (!$type_result['valid']) {
                $errors = array_merge($errors, $type_result['errors']);
            }
            if ($type_result['sanitized'] !== $value) {
                $sanitized = $type_result['sanitized'];
            }
        }
        
        // Custom rules
        foreach ($rules as $rule_name => $rule_config) {
            if (in_array($rule_name, ['type', 'required'])) {
                continue;
            }
            
            $rule_result = self::apply_rule($sanitized, $rule_name, $rule_config);
            
            if (!$rule_result['valid']) {
                $errors = array_merge($errors, $rule_result['errors']);
            }
            
            if (isset($rule_result['warnings'])) {
                $warnings = array_merge($warnings, $rule_result['warnings']);
            }
            
            if (isset($rule_result['sanitized'])) {
                $sanitized = $rule_result['sanitized'];
            }
        }
        
        return compact('errors', 'warnings', 'sanitized');
    }
    
    /**
     * Validate data type
     *
     * @param mixed $value Value to validate
     * @param string $type Expected type
     * @return array
     */
    private static function validate_type($value, $type) {
        $errors = [];
        $sanitized = $value;
        
        switch ($type) {
            case 'string':
                if (!is_string($value)) {
                    $sanitized = (string) $value;
                }
                break;
                
            case 'integer':
            case 'int':
                if (!is_int($value)) {
                    if (is_numeric($value)) {
                        $sanitized = (int) $value;
                    } else {
                        $errors[] = 'Must be an integer';
                    }
                }
                break;
                
            case 'float':
            case 'double':
                if (!is_float($value) && !is_int($value)) {
                    if (is_numeric($value)) {
                        $sanitized = (float) $value;
                    } else {
                        $errors[] = 'Must be a number';
                    }
                }
                break;
                
            case 'boolean':
            case 'bool':
                if (!is_bool($value)) {
                    $sanitized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($sanitized === null) {
                        $errors[] = 'Must be a boolean value';
                    }
                }
                break;
                
            case 'array':
                if (!is_array($value)) {
                    $errors[] = 'Must be an array';
                }
                break;
                
            case 'email':
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Must be a valid email address';
                }
                break;
                
            case 'url':
                if (!filter_var($value, FILTER_VALIDATE_URL)) {
                    $errors[] = 'Must be a valid URL';
                }
                break;
                
            case 'ip':
                if (!filter_var($value, FILTER_VALIDATE_IP)) {
                    $errors[] = 'Must be a valid IP address';
                }
                break;
                
            case 'timestamp':
                if (!is_numeric($value) || $value < 0) {
                    $errors[] = 'Must be a valid timestamp';
                }
                break;
                
            case 'date':
                if (!strtotime($value)) {
                    $errors[] = 'Must be a valid date';
                }
                break;
                
            default:
                // Check for custom type validator
                if (isset(self::$validators[$type])) {
                    return call_user_func(self::$validators[$type], $value);
                } else {
                    $errors[] = "Unknown validation type: {$type}";
                }
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'sanitized' => $sanitized,
        ];
    }
    
    /**
     * Apply validation rule
     *
     * @param mixed $value Value to validate
     * @param string $rule_name Rule name
     * @param mixed $rule_config Rule configuration
     * @return array
     */
    private static function apply_rule($value, $rule_name, $rule_config) {
        $errors = [];
        $warnings = [];
        $sanitized = $value;
        
        switch ($rule_name) {
            case 'min_length':
                if (strlen($value) < $rule_config) {
                    $errors[] = "Must be at least {$rule_config} characters";
                }
                break;
                
            case 'max_length':
                if (strlen($value) > $rule_config) {
                    $errors[] = "Must not exceed {$rule_config} characters";
                    $sanitized = substr($value, 0, $rule_config);
                    $warnings[] = "Value truncated to {$rule_config} characters";
                }
                break;
                
            case 'min':
                if (is_numeric($value) && $value < $rule_config) {
                    $errors[] = "Must be at least {$rule_config}";
                }
                break;
                
            case 'max':
                if (is_numeric($value) && $value > $rule_config) {
                    $errors[] = "Must not exceed {$rule_config}";
                }
                break;
                
            case 'in':
                if (!in_array($value, $rule_config)) {
                    $allowed = implode(', ', $rule_config);
                    $errors[] = "Must be one of: {$allowed}";
                }
                break;
                
            case 'pattern':
            case 'regex':
                if (!preg_match($rule_config, $value)) {
                    $errors[] = 'Does not match required pattern';
                }
                break;
                
                case 'sanitize':
                switch ($rule_config) {
                    case 'html':
                        $sanitized = \wp_kses_post($value);
                        break;
                    case 'text':
                        $sanitized = \sanitize_text_field($value);
                        break;
                    case 'textarea':
                        $sanitized = \sanitize_textarea_field($value);
                        break;
                    case 'url':
                        $sanitized = \esc_url_raw($value);
                        break;
                    case 'email':
                        $sanitized = \sanitize_email($value);
                        break;
                }
                break;            case 'custom':
                if (is_callable($rule_config)) {
                    $result = call_user_func($rule_config, $value);
                    if (is_array($result)) {
                        return $result;
                    } else {
                        if (!$result) {
                            $errors[] = 'Custom validation failed';
                        }
                    }
                }
                break;
                
            default:
                // Check for registered rule
                if (isset(self::$rules[$rule_name])) {
                    return call_user_func(self::$rules[$rule_name], $value, $rule_config);
                }
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
            'sanitized' => $sanitized,
        ];
    }
    
    /**
     * Check if value is empty
     *
     * @param mixed $value Value to check
     * @return bool
     */
    private static function is_empty_value($value) {
        if ($value === null || $value === '') {
            return true;
        }
        
        if (is_array($value) && empty($value)) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Register custom validation rule
     *
     * @param string $name Rule name
     * @param callable $callback Rule callback
     */
    public static function register_rule($name, callable $callback) {
        self::$rules[$name] = $callback;
        
        Logger::debug('Custom validation rule registered', [
            'name' => $name,
        ]);
    }
    
    /**
     * Register custom type validator
     *
     * @param string $type Type name
     * @param callable $callback Validator callback
     */
    public static function register_validator($type, callable $callback) {
        self::$validators[$type] = $callback;
        
        Logger::debug('Custom type validator registered', [
            'type' => $type,
        ]);
    }
    
    /**
     * Register default rules
     */
    private static function register_default_rules() {
        // Click-specific validations
        self::register_rule('click_id', function($value) {
            $errors = [];
            
            if (!preg_match('/^[a-f0-9]{32}$/', $value)) {
                $errors[] = 'Invalid click ID format';
            }
            
            return [
                'valid' => empty($errors),
                'errors' => $errors,
            ];
        });
        
        self::register_rule('user_agent', function($value) {
            $errors = [];
            $warnings = [];
            
            if (strlen($value) > 512) {
                $warnings[] = 'User agent string is unusually long';
            }
            
            if (empty(trim($value))) {
                $warnings[] = 'Empty user agent detected';
            }
            
            return [
                'valid' => true,
                'warnings' => $warnings,
            ];
        });
        
        self::register_rule('ip_address', function($value) {
            $errors = [];
            
            if (!filter_var($value, FILTER_VALIDATE_IP)) {
                $errors[] = 'Invalid IP address';
            }
            
            // Check for private/local IPs
            if (filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                // This is a private/local IP - might be expected in some cases
            }
            
            return [
                'valid' => empty($errors),
                'errors' => $errors,
            ];
        });
    }
    
    /**
     * Register default type validators
     */
    private static function register_default_validators() {
        self::register_validator('post_id', function($value) {
            $errors = [];
            $sanitized = (int) $value;
            
            if ($sanitized <= 0) {
                $errors[] = 'Post ID must be a positive integer';
            }
            
            return [
                'valid' => empty($errors),
                'errors' => $errors,
                'sanitized' => $sanitized,
            ];
        });
        
        self::register_validator('json', function($value) {
            $errors = [];
            
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $errors[] = 'Invalid JSON format';
                } else {
                    $value = $decoded;
                }
            }
            
            return [
                'valid' => empty($errors),
                'errors' => $errors,
                'sanitized' => $value,
            ];
        });
    }
    
    /**
     * Get validation schema for click data
     *
     * @return array
     */
    public static function get_click_schema() {
        return [
            'link_id' => [
                'type' => 'post_id',
                'required' => true,
            ],
            'user_ip' => [
                'type' => 'ip',
                'required' => true,
                'custom' => 'ip_address',
            ],
            'user_agent' => [
                'type' => 'string',
                'max_length' => 512,
                'sanitize' => 'text',
                'custom' => 'user_agent',
            ],
            'referrer' => [
                'type' => 'url',
                'required' => false,
                'sanitize' => 'url',
            ],
            'click_time' => [
                'type' => 'timestamp',
                'required' => true,
            ],
            'click_id' => [
                'type' => 'string',
                'required' => true,
                'custom' => 'click_id',
            ],
            'metadata' => [
                'type' => 'json',
                'required' => false,
            ],
        ];
    }
}

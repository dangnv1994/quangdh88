<?php
/**
 * Validation Result
 *
 * Result object for data validation operations
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.0.0
 */

namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * ValidationResult class
 */
class ValidationResult {

    private $data;

    public function __construct(array $data) {
        $this->data = $data;
    }

    public function is_valid() {
        return $this->data['valid'] ?? false;
    }

    public function get_errors() {
        return $this->data['errors'] ?? [];
    }

    public function get_warnings() {
        return $this->data['warnings'] ?? [];
    }

    public function get_sanitized() {
        return $this->data['sanitized'] ?? [];
    }

    public function get_execution_time() {
        return $this->data['execution_time'] ?? 0;
    }

    public function has_errors() {
        return !empty($this->get_errors());
    }

    public function has_warnings() {
        return !empty($this->get_warnings());
    }

    public function get_first_error() {
        $errors = $this->get_errors();

        if (empty($errors)) {
            return null;
        }

        $first_field = array_key_first($errors);
        $field_errors = $errors[$first_field];

        return is_array($field_errors) ? $field_errors[0] : $field_errors;
    }

    public function to_array() {
        return $this->data;
    }
}

<?php

namespace Frumbik\AffiliateHub\Modules;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Module Manager
 *
 * @package AffiliateHub
 * @subpackage Modules
 */

/**
 * Module Manager class
 */
class ModuleManager {
    
    /**
     * Registered modules
     *
     * @var array
     */
    private $modules = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->load_modules();
        add_action('init', array($this, 'init_modules'));
    }
    
    /**
     * Load available modules
     */
    private function load_modules() {
        // Core modules that are always loaded
        $core_modules = array(
            'LinkShortener' => '\\Frumbik\\AffiliateHub\\Modules\\LinkShortener',
            'ClickTracker' => '\\Frumbik\\AffiliateHub\\Modules\\ClickTracker',
            'LinkScanner' => '\\Frumbik\\AffiliateHub\\Modules\\LinkScanner',
            'KeywordsAutolinker' => '\\Frumbik\\AffiliateHub\\Modules\\KeywordsAutolinker',
            'GeoLocation' => '\\Frumbik\\AffiliateHub\\Modules\\GeoLocation',
            'AmazonProducts' => '\\Frumbik\\AffiliateHub\\Modules\\AmazonProducts\\AmazonProducts',
            'GoogleAnalytics' => '\\Frumbik\\AffiliateHub\\Modules\\GoogleAnalytics\\GoogleAnalytics',
        );
        
        foreach ($core_modules as $name => $class) {
            if (class_exists($class)) {
                $this->register_module($name, new $class());
            }
        }
        
        // Allow other plugins/themes to register modules
    \do_action('frumbik_register_modules', $this);
    }
    
    /**
     * Register a module
     *
     * @param string $name Module name
     * @param ModuleInterface $module Module instance
     */
    public function register_module($name, $module) {
        if ($module instanceof ModuleInterface) {
            $this->modules[$name] = $module;
        }
    }
    
    /**
     * Get a module by name
     *
     * @param string $name Module name
     * @return ModuleInterface|null
     */
    public function get_module($name) {
        return isset($this->modules[$name]) ? $this->modules[$name] : null;
    }
    
    /**
     * Get all modules
     *
     * @return array
     */
    public function get_modules() {
        return $this->modules;
    }
    
    /**
     * Check if a module is registered
     *
     * @param string $name Module name
     * @return bool
     */
    public function has_module($name) {
        return isset($this->modules[$name]);
    }
    
    /**
     * Initialize all modules
     */
    public function init_modules() {
        foreach ($this->modules as $name => $module) {
            // Always call init() — modules handle their own disabled state
            // (e.g., cleaning up cron events when disabled).
            $module->init();
        }

    \do_action('frumbik_modules_initialized', $this->modules);
    }
    
    /**
     * Enable a module
     *
     * @param string $name Module name
     * @return bool
     */
    public function enable_module($name) {
        if (isset($this->modules[$name])) {
            $module = $this->modules[$name];
            if (method_exists($module, 'enable')) {
                return $module->enable();
            }
        }
        return false;
    }
    
    /**
     * Disable a module
     *
     * @param string $name Module name
     * @return bool
     */
    public function disable_module($name) {
        if (isset($this->modules[$name])) {
            $module = $this->modules[$name];
            if (method_exists($module, 'disable')) {
                return $module->disable();
            }
        }
        return false;
    }
    
    /**
     * Get module information
     *
     * @param string $name Module name
     * @return array|null
     */
    public function get_module_info($name) {
        if (isset($this->modules[$name])) {
            $module = $this->modules[$name];
            if (method_exists($module, 'get_info')) {
                return $module->get_info();
            }
        }
        return null;
    }
}

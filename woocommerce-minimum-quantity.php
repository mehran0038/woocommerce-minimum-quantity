<?php
/**
 * Plugin Name: WooCommerce Minimum Quantity per Product
 * Plugin URI: https://github.com/yourusername/woocommerce-minimum-quantity
 * Description: Set minimum quantity requirement for each product individually in WooCommerce. Customers must add at least the minimum quantity to cart.
 * Version: 1.0.0
 * Author: Mehran Khan
 * Author URI: https://portfolio.gitxpert.com
 * Text Domain: woocommerce-minimum-quantity
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.2
 * WC requires at least: 3.0
 * WC tested up to: 8.0
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * 
 * Copyright (C) 2024 Mehran Khan
 * 
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 * 
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Check if WooCommerce is active
if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    add_action('admin_notices', function() {
        ?>
        <div class="notice notice-error">
            <p><?php _e('WooCommerce Minimum Quantity per Product requires WooCommerce to be installed and active.', 'woocommerce-minimum-quantity'); ?></p>
        </div>
        <?php
    });
    return;
}

// Define plugin constants
define('WCMQ_PLUGIN_VERSION', '1.0.0');
define('WCMQ_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WCMQ_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Main Plugin Class
 */
class WooCommerce_Minimum_Quantity {
    
    /**
     * Instance of this class
     */
    private static $instance = null;
    
    /**
     * Get instance of this class
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        // Initialize plugin
        add_action('plugins_loaded', array($this, 'init'));
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Load text domain
        load_plugin_textdomain('woocommerce-minimum-quantity', false, dirname(plugin_basename(__FILE__)) . '/languages');
        
        // Add minimum quantity field to product edit page
        add_action('woocommerce_product_options_inventory_product_data', array($this, 'add_minimum_quantity_field'));
        
        // Add minimum quantity field to variation
        add_action('woocommerce_product_after_variable_attributes', array($this, 'add_variation_minimum_quantity_field'), 10, 3);
        
        // Save minimum quantity
        add_action('woocommerce_process_product_meta', array($this, 'save_minimum_quantity'));
        add_action('woocommerce_save_product_variation', array($this, 'save_variation_minimum_quantity'), 10, 2);
        
        // Validate minimum quantity when adding to cart
        add_filter('woocommerce_add_to_cart_validation', array($this, 'validate_minimum_quantity'), 10, 5);
        
        // Validate cart quantities
        add_action('woocommerce_check_cart_items', array($this, 'validate_cart_quantities'));
        
        // Add notice on product page if quantity is below minimum
        add_action('woocommerce_single_product_summary', array($this, 'display_minimum_quantity_notice'), 25);
    }
    
    /**
     * Add minimum quantity field to product edit page
     */
    public function add_minimum_quantity_field() {
        global $post;
        
        echo '<div class="options_group">';
        
        woocommerce_wp_text_input(array(
            'id'          => '_minimum_quantity',
            'label'       => __('Minimum Quantity', 'woocommerce-minimum-quantity'),
            'placeholder' => __('No minimum', 'woocommerce-minimum-quantity'),
            'desc_tip'    => true,
            'description' => __('Set the minimum quantity required for this product. Leave empty for no minimum.', 'woocommerce-minimum-quantity'),
            'type'        => 'number',
            'custom_attributes' => array(
                'step' => '1',
                'min'  => '1'
            )
        ));
        
        echo '</div>';
    }
    
    /**
     * Add minimum quantity field to variation
     */
    public function add_variation_minimum_quantity_field($loop, $variation_data, $variation) {
        $min_qty = get_post_meta($variation->ID, '_minimum_quantity', true);
        
        echo '<div class="form-row form-row-full">';
        
        woocommerce_wp_text_input(array(
            'id'            => '_minimum_quantity[' . $loop . ']',
            'name'          => '_minimum_quantity[' . $loop . ']',
            'label'         => __('Minimum Quantity', 'woocommerce-minimum-quantity'),
            'placeholder'   => __('No minimum', 'woocommerce-minimum-quantity'),
            'desc_tip'      => true,
            'description'   => __('Set the minimum quantity required for this variation. Leave empty for no minimum.', 'woocommerce-minimum-quantity'),
            'value'         => $min_qty ? $min_qty : '',
            'type'          => 'number',
            'custom_attributes' => array(
                'step' => '1',
                'min'  => '1'
            ),
            'wrapper_class' => 'form-row form-row-full'
        ));
        
        echo '</div>';
    }
    
    /**
     * Save minimum quantity for simple product
     */
    public function save_minimum_quantity($post_id) {
        $minimum_quantity = isset($_POST['_minimum_quantity']) ? sanitize_text_field($_POST['_minimum_quantity']) : '';
        
        if (!empty($minimum_quantity) && is_numeric($minimum_quantity) && $minimum_quantity > 0) {
            update_post_meta($post_id, '_minimum_quantity', absint($minimum_quantity));
        } else {
            delete_post_meta($post_id, '_minimum_quantity');
        }
    }
    
    /**
     * Save minimum quantity for variation
     */
    public function save_variation_minimum_quantity($variation_id, $loop) {
        $minimum_quantity = isset($_POST['_minimum_quantity'][$loop]) ? sanitize_text_field($_POST['_minimum_quantity'][$loop]) : '';
        
        if (!empty($minimum_quantity) && is_numeric($minimum_quantity) && $minimum_quantity > 0) {
            update_post_meta($variation_id, '_minimum_quantity', absint($minimum_quantity));
        } else {
            delete_post_meta($variation_id, '_minimum_quantity');
        }
    }
    
    /**
     * Get minimum quantity for a product
     */
    private function get_minimum_quantity($product_id, $variation_id = 0) {
        // Check variation first
        if ($variation_id > 0) {
            $min_qty = get_post_meta($variation_id, '_minimum_quantity', true);
            if (!empty($min_qty)) {
                return absint($min_qty);
            }
        }
        
        // Check product
        $min_qty = get_post_meta($product_id, '_minimum_quantity', true);
        if (!empty($min_qty)) {
            return absint($min_qty);
        }
        
        return 0;
    }
    
    /**
     * Validate minimum quantity when adding to cart
     */
    public function validate_minimum_quantity($passed, $product_id, $quantity, $variation_id = 0, $variations = array()) {
        $min_qty = $this->get_minimum_quantity($product_id, $variation_id);
        
        if ($min_qty > 0 && $quantity < $min_qty) {
            $product = wc_get_product($variation_id > 0 ? $variation_id : $product_id);
            $product_name = $product ? $product->get_name() : __('Product', 'woocommerce-minimum-quantity');
            
            wc_add_notice(
                sprintf(
                    __('%s requires a minimum quantity of %d. You have added %d.', 'woocommerce-minimum-quantity'),
                    $product_name,
                    $min_qty,
                    $quantity
                ),
                'error'
            );
            
            return false;
        }
        
        return $passed;
    }
    
    /**
     * Validate cart quantities
     */
    public function validate_cart_quantities() {
        if (WC()->cart->is_empty()) {
            return;
        }
        
        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            $product_id = $cart_item['product_id'];
            $variation_id = isset($cart_item['variation_id']) ? $cart_item['variation_id'] : 0;
            $quantity = $cart_item['quantity'];
            
            $min_qty = $this->get_minimum_quantity($product_id, $variation_id);
            
            if ($min_qty > 0 && $quantity < $min_qty) {
                $product = wc_get_product($variation_id > 0 ? $variation_id : $product_id);
                $product_name = $product ? $product->get_name() : __('Product', 'woocommerce-minimum-quantity');
                
                wc_add_notice(
                    sprintf(
                        __('%s requires a minimum quantity of %d. Current quantity: %d. Please update your cart.', 'woocommerce-minimum-quantity'),
                        $product_name,
                        $min_qty,
                        $quantity
                    ),
                    'error'
                );
                
                // Prevent checkout
                remove_action('woocommerce_proceed_to_checkout', 'woocommerce_button_proceed_to_checkout', 20);
            }
        }
    }
    
    /**
     * Display minimum quantity notice on product page
     */
    public function display_minimum_quantity_notice() {
        global $product;
        
        if (!$product) {
            return;
        }
        
        $product_id = $product->get_id();
        $min_qty = 0;
        
        // For variable products, check if any variation has minimum quantity
        if ($product->is_type('variable')) {
            $variations = $product->get_available_variations();
            foreach ($variations as $variation) {
                $var_min_qty = get_post_meta($variation['variation_id'], '_minimum_quantity', true);
                if (!empty($var_min_qty) && ($min_qty == 0 || $var_min_qty < $min_qty)) {
                    $min_qty = absint($var_min_qty);
                }
            }
        } else {
            $min_qty = $this->get_minimum_quantity($product_id);
        }
        
        if ($min_qty > 0) {
            echo '<div class="woocommerce-info wcmq-minimum-quantity-notice" style="margin: 1em 0; padding: 1em; background: #e7f3ff; border-left: 4px solid #2271b1; border-radius: 4px;">';
            echo '<strong>' . __('Minimum Quantity:', 'woocommerce-minimum-quantity') . '</strong> ';
            echo sprintf(
                __('This product requires a minimum quantity of %d.', 'woocommerce-minimum-quantity'),
                $min_qty
            );
            echo '</div>';
        }
    }
}

// Initialize the plugin
WooCommerce_Minimum_Quantity::get_instance();


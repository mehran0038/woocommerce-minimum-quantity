<?php
/**
 * Uninstall script for WooCommerce Minimum Quantity per Product Plugin
 * 
 * This file is executed when the plugin is uninstalled.
 * It removes all plugin meta data from the database.
 */

// Exit if uninstall not called from WordPress
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete minimum quantity meta for all products
global $wpdb;

// Delete from postmeta table
$wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_minimum_quantity'");

// For multisite installations
if (is_multisite()) {
    $blog_ids = $wpdb->get_col("SELECT blog_id FROM $wpdb->blogs");
    
    foreach ($blog_ids as $blog_id) {
        switch_to_blog($blog_id);
        $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_minimum_quantity'");
        restore_current_blog();
    }
}


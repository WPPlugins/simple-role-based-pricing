<?php

defined('ABSPATH') or die('No direct access!');

require_once ABSPATH . 'wp-admin/includes/file.php';

$GLOBALS["simproba_is_debug_active"] = false;

function simproba_debug_log($message, $active = true) {
    if ($active && $GLOBALS["simproba_is_debug_active"]) {
        if (is_array($message) || is_object($message)) {
            $message = print_r($message, true);
        }
        $upload_dir = wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/simple-role-based-pricing';
        $log_file = $log_dir . '/simproba-debug.log';
        if (!file_exists($log_dir)) {
            if (!wp_mkdir_p($log_dir)) {
                error_log("Simple Role Based Pricing: Impossible de créer le dossier de log $log_dir");
                return;
            }
            file_put_contents($log_dir . '/index.php', '<?php // Silence is golden');
            global $wp_filesystem;
            if (!WP_Filesystem()) {
                error_log("Simple Role Based Pricing: Impossible d'initialiser WP_Filesystem");
                return;
            }
            $wp_filesystem->chmod($log_dir . '/index.php', 0644);
        }
        if (!file_exists($log_file)) {
            if (!file_put_contents($log_file, '')) {
                error_log("Simple Role Based Pricing: Impossible de créer le fichier de log $log_file");
                return;
            }
            global $wp_filesystem;
            if (!WP_Filesystem()) {
                error_log("Simple Role Based Pricing: Impossible d'initialiser WP_Filesystem");
                return;
            }
            $wp_filesystem->chmod($log_file, 0644);
        }
        global $wp_filesystem;
        if (!WP_Filesystem()) {
            error_log("Simple Role Based Pricing: Impossible d'initialiser WP_Filesystem");
            return;
        }
        if (!$wp_filesystem->is_writable($log_dir)) {
            error_log("Simple Role Based Pricing: Dossier de log $log_dir non inscriptible");
            return;
        }
        if (!$wp_filesystem->is_writable($log_file)) {
            error_log("Simple Role Based Pricing: Fichier de log $log_file non inscriptible");
            if (!$wp_filesystem->chmod($log_file, 0644)) {
                error_log("Simple Role Based Pricing: Impossible de changer les permissions du fichier $log_file");
                return;
            }
        }
        $timestamp = gmdate('Y-m-d H:i:s');
        $log_message = "[$timestamp] $message\n";
        $wp_filesystem->put_contents($log_file, $log_message, FILE_APPEND);
    }
}

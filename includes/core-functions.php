<?php
defined('ABSPATH') or die('No direct access!');

$GLOBALS["simproba_is_debug_active"] = true;

function simproba_debug_log($message, $active = true) {
    if ($active && $GLOBALS["simproba_is_debug_active"]) {
        if (is_array($message) || is_object($message)) {
            $message = print_r($message, true);
        }

        $upload_dir = wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/simple-role-based-pricing';
        $log_file = $log_dir . '/simproba-debug.log';

        // Create directory if it doesn't exist
        if (!file_exists($log_dir)) {
            if (!wp_mkdir_p($log_dir)) {
                error_log("Simple Role Based Pricing: Impossible de créer le dossier de log $log_dir");
                return;
            }
            // Create an index.php to prevent directory browsing
            file_put_contents($log_dir . '/index.php', '<?php // Silence is golden');
        }

        // Create log file if it doesn't exist
        if (!file_exists($log_file)) {
            if (!file_put_contents($log_file, '')) {
                error_log("Simple Role Based Pricing: Impossible de créer le fichier de log $log_file");
                return;
            }
            chmod($log_file, 0644);
        }

        if (!is_writable($log_file)) {
            error_log("Simple Role Based Pricing: Fichier de log $log_file non inscriptible");
            return;
        }

        $timestamp = date('Y-m-d H:i:s');
        $log_message = "[$timestamp] $message\n";
        file_put_contents($log_file, $log_message, FILE_APPEND);
    }
}

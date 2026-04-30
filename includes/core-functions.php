<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'simproba_debug_log' ) ) {
	function simproba_debug_log( $message, ...$args ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		// Initialisation de WP_Filesystem
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$log_dir  = WP_CONTENT_DIR . '/uploads/simple-role-based-pricing';
		$log_file = $log_dir . '/simproba-debug.log';

		// Vérification et création du dossier
		if ( ! $wp_filesystem->is_dir( $log_dir ) ) {
			if ( ! wp_mkdir_p( $log_dir ) ) {
				return;
			}
			// Création du fichier index.php pour la sécurité
			$wp_filesystem->put_contents( $log_dir . '/index.php', '<?php // Silence is golden', 0644 );
		}

		// Préparation du message
		$timestamp         = gmdate( 'Y-m-d H:i:s' );
		$formatted_message = vsprintf( $message, $args );
		$log_entry         = "[$timestamp] $formatted_message\n";

		// Lecture du contenu existant et ajout de la nouvelle ligne
		// (Alternative à fopen 'a' pour respecter WP_Filesystem)
		$existing_content = '';
		if ( $wp_filesystem->exists( $log_file ) ) {
			$existing_content = $wp_filesystem->get_contents( $log_file );
		}

		if ( ! $wp_filesystem->put_contents( $log_file, $existing_content . $log_entry, 0644 ) ) {
			// Si l'écriture échoue via Filesystem, on peut tenter un error_log classique en dernier recours
			// error_log( 'Simproba: Impossible d’écrire dans le fichier de log.' );
		}
	}
}

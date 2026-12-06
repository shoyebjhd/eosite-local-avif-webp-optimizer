<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_imageforge_settings' );
delete_option( 'eosite_imageforge_stats' );
delete_post_meta_by_key( '_eosite_imageforge_done' );


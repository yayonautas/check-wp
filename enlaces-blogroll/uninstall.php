<?php
// al borrar el plugin, borra también el registro de enlaces exportados
defined('WP_UNINSTALL_PLUGIN') || exit;

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $sitio) {
        switch_to_blog($sitio);
        delete_option('enlaces_blogroll_exportados');
        restore_current_blog();
    }
} else {
    delete_option('enlaces_blogroll_exportados');
}

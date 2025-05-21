<?php
defined('ABSPATH') or die('No direct access!');

function simproba_get_roles() {
    $roles = wp_roles()->get_names();
    simproba_debug_log('Rôles récupérés : ' . implode(', ', array_keys($roles)));
    return array_keys($roles);
}

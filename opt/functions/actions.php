<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Get icons from admin ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'csf_get_icons' ) ) {
  function csf_get_icons() {

    $nonce = ( ! empty( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';

    if ( ! wp_verify_nonce( $nonce, 'csf_icon_nonce' ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'sakurairo_csf' ) ) );
    }

    ob_start();

    $icon_library = ( apply_filters( 'csf_fa4', false ) ) ? 'fa4' : 'fa5';

    Sakurairo_CSF::include_plugin_file( 'fields/icon/'. $icon_library .'-icons.php' );

    $icon_lists = apply_filters( 'csf_field_icon_add_icons', csf_get_default_icons() );

    if ( ! empty( $icon_lists ) ) {

      foreach ( $icon_lists as $list ) {

        echo ( count( $icon_lists ) >= 2 ) ? '<div class="csf-icon-title">'. esc_attr( $list['title'] ) .'</div>' : '';

        foreach ( $list['icons'] as $icon ) {
          echo '<i title="'. esc_attr( $icon ) .'" class="'. esc_attr( $icon ) .'"></i>';
        }

      }

    } else {

      echo '<div class="csf-error-text">'. esc_html__( 'No data available.', 'sakurairo_csf' ) .'</div>';

    }

    $content = ob_get_clean();

    wp_send_json_success( array( 'content' => $content ) );

  }
  add_action( 'wp_ajax_csf-get-icons', 'csf_get_icons' );
}

/**
 * Return the capability for a registered CSF options key.
 *
 * Backup actions must not accept an arbitrary option name supplied by the
 * request. Only option pages registered in the current request are valid.
 */
if ( ! function_exists( 'csf_backup_option_capability' ) ) {
  function csf_backup_option_capability( $unique ) {

    if (
      ! is_string( $unique )
      || '' === $unique
      || ! class_exists( 'Sakurairo_CSF' )
      || ! isset( Sakurairo_CSF::$args['admin_options'][$unique] )
    ) {
      return false;
    }

    $args = Sakurairo_CSF::$args['admin_options'][$unique];
    return ( ! empty( $args['menu_capability'] ) && is_string( $args['menu_capability'] ) )
      ? $args['menu_capability']
      : 'manage_options';

  }
}

/**
 * Sanitize imported values exactly as the normal CSF save path does.
 */
if ( ! function_exists( 'csf_sanitize_import_options' ) ) {
  function csf_sanitize_import_options( $unique, $options ) {

    $sections        = isset( Sakurairo_CSF::$args['sections'][$unique] ) ? Sakurairo_CSF::$args['sections'][$unique] : array();
    $current_options = get_option( $unique, array() );
    $current_options = is_array( $current_options ) ? $current_options : array();
    $data            = array();

    foreach ( $sections as $section ) {
      if ( empty( $section['fields'] ) || ! is_array( $section['fields'] ) ) {
        continue;
      }

      foreach ( $section['fields'] as $field ) {
        if ( empty( $field['id'] ) ) {
          continue;
        }

        $field_id    = $field['id'];
        $field_value = array_key_exists( $field_id, $options ) ? $options[$field_id] : '';

        if ( ! isset( $field['sanitize'] ) ) {
          $data[$field_id] = is_array( $field_value )
            ? wp_kses_post_deep( $field_value )
            : wp_kses_post( $field_value );
        } elseif ( is_callable( $field['sanitize'] ) ) {
          $data[$field_id] = call_user_func( $field['sanitize'], $field_value );
        } else {
          $data[$field_id] = $field_value;
        }

        if ( isset( $field['validate'] ) && is_callable( $field['validate'] ) ) {
          $validation_error = call_user_func( $field['validate'], $field_value );
          if ( ! empty( $validation_error ) ) {
            $data[$field_id] = array_key_exists( $field_id, $current_options )
              ? $current_options[$field_id]
              : '';
          }
        }
      }
    }

    return $data;

  }
}

/**
 *
 * Export
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'csf_export' ) ) {
  function csf_export() {

    $nonce  = ( ! empty( $_GET[ 'nonce' ] ) && is_string( $_GET[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ 'nonce' ] ) ) : '';
    $unique = ( ! empty( $_GET[ 'unique' ] ) && is_string( $_GET[ 'unique' ] ) ) ? sanitize_key( wp_unslash( $_GET[ 'unique' ] ) ) : '';

    if ( ! wp_verify_nonce( $nonce, 'csf_backup_nonce' ) ) {
      die( esc_html__( 'Error: Invalid nonce verification.', 'sakurairo_csf' ) );
    }

    $capability = csf_backup_option_capability( $unique );
    if ( false === $capability ) {
      die( esc_html__( 'Error: Invalid key.', 'sakurairo_csf' ) );
    }

    if ( ! current_user_can( $capability ) ) {
      wp_die( esc_html__( 'Error: You do not have permission to do that.', 'sakurairo_csf' ), '', array( 'response' => 403 ) );
    }

    // Export
    header('Content-Type: application/json');
    header('Content-disposition: attachment; filename=backup-'. gmdate( 'd-m-Y' ) .'.json');
    header('Content-Transfer-Encoding: binary');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo json_encode( get_option( $unique ) );

    die();

  }
  add_action( 'wp_ajax_csf-export', 'csf_export' );
}

/**
 *
 * Import Ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'csf_import_ajax' ) ) {
  function csf_import_ajax() {

    $nonce  = ( ! empty( $_POST[ 'nonce' ] ) && is_string( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';
    $unique = ( ! empty( $_POST[ 'unique' ] ) && is_string( $_POST[ 'unique' ] ) ) ? sanitize_key( wp_unslash( $_POST[ 'unique' ] ) ) : '';
    $data   = ( ! empty( $_POST[ 'data' ] ) && is_string( $_POST[ 'data' ] ) )
      ? json_decode( wp_unslash( trim( $_POST[ 'data' ] ) ), true )
      : null;

    if ( ! wp_verify_nonce( $nonce, 'csf_backup_nonce' ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'sakurairo_csf' ) ) );
    }

    $capability = csf_backup_option_capability( $unique );
    if ( false === $capability ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid key.', 'sakurairo_csf' ) ) );
    }

    if ( ! current_user_can( $capability ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: You do not have permission to do that.', 'sakurairo_csf' ) ), 403 );
    }

    if ( JSON_ERROR_NONE !== json_last_error() || empty( $data ) || ! is_array( $data ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: The response is not a valid JSON response.', 'sakurairo_csf' ) ) );
    }

    // Success
    update_option( $unique, csf_sanitize_import_options( $unique, $data ) );

    wp_send_json_success();

  }
  add_action( 'wp_ajax_csf-import', 'csf_import_ajax' );
}

/**
 *
 * Reset Ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'csf_reset_ajax' ) ) {
  function csf_reset_ajax() {

    $nonce  = ( ! empty( $_POST[ 'nonce' ] ) && is_string( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';
    $unique = ( ! empty( $_POST[ 'unique' ] ) && is_string( $_POST[ 'unique' ] ) ) ? sanitize_key( wp_unslash( $_POST[ 'unique' ] ) ) : '';

    if ( ! wp_verify_nonce( $nonce, 'csf_backup_nonce' ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'sakurairo_csf' ) ) );
    }

    $capability = csf_backup_option_capability( $unique );
    if ( false === $capability ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid key.', 'sakurairo_csf' ) ) );
    }

    if ( ! current_user_can( $capability ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: You do not have permission to do that.', 'sakurairo_csf' ) ), 403 );
    }

    // Use update_option instead of delete_option so option-level security
    // filters can preserve fields the current user is not allowed to change.
    update_option( $unique, array() );

    wp_send_json_success();

  }
  add_action( 'wp_ajax_csf-reset', 'csf_reset_ajax' );
}

/**
 *
 * Chosen Ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'csf_chosen_ajax' ) ) {
  function csf_chosen_ajax() {

    $nonce = ( ! empty( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';
    $type  = ( ! empty( $_POST[ 'type' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'type' ] ) ) : '';
    $term  = ( ! empty( $_POST[ 'term' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'term' ] ) ) : '';
    $query = ( ! empty( $_POST[ 'query_args' ] ) ) ? wp_kses_post_deep( $_POST[ 'query_args' ] ) : array();

    if ( ! wp_verify_nonce( $nonce, 'csf_chosen_ajax_nonce' ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'sakurairo_csf' ) ) );
    }

    if ( empty( $type ) || empty( $term ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid term ID.', 'sakurairo_csf' ) ) );
    }

    $capability = apply_filters( 'csf_chosen_ajax_capability', 'manage_options' );

    if ( ! current_user_can( $capability ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: You do not have permission to do that.', 'sakurairo_csf' ) ) );
    }

    // Success
    $options = CSF_Fields::field_data( $type, $term, $query );

    wp_send_json_success( $options );

  }
  add_action( 'wp_ajax_csf-chosen', 'csf_chosen_ajax' );
}

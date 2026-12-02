<?php
/** Native department editing and default resolution. @package LiveSupportTickets */
defined( 'ABSPATH' ) || exit;

final class VWS_Support_Departments {
	private const DEFAULTS = array(
		'setup'   => 'departmentDefaultSetup',
		'support' => 'departmentDefaultSupport',
		'general' => 'departmentDefaultGeneral',
	);

	public static function pick( array $options, array $available, int $requested = 0, string $kind = 'general' ): array {
		$ids = array();
		foreach ( $available as $department ) $ids[ (int) $department['value'] ] = $department;
		$preferred = (int) ( $options[ self::DEFAULTS[ $kind ] ?? self::DEFAULTS['general'] ] ?? 0 );
		$fallback = (int) ( $options[ self::DEFAULTS['general'] ] ?? 0 );
		return $ids[ $requested ] ?? $ids[ $preferred ] ?? $ids[ $fallback ] ?? ( reset( $ids ) ?: array() );
	}

	private static function normalize( array $rows, array $previous ): ?array {
		if ( count( $rows ) > 80 ) return null;
		$departments = array();
		foreach ( $rows as $id => $row ) {
			if ( ! ctype_digit( (string) $id ) || $id < 1 || $id > 99999 || ! is_array( $row ) || ! is_scalar( $row['type'] ?? null ) ) return null;
			if ( '1' === ( $row['remove'] ?? '' ) ) continue;
			$name = $row['text'] ?? '';
			if ( '' === $name && ! isset( $previous[ $id ] ) ) continue;
			if ( ! is_string( $name ) || '' === sanitize_text_field( $name ) || strlen( $name ) > 160 || ! preg_match( '/\A\d{1,2}\z/', (string) $row['type'] ) ) return null;
			$entry = array_replace( $previous[ $id ] ?? array(), array( 'text' => sanitize_text_field( $name ), 'type' => (string) $row['type'] ) );
			foreach ( array( 'fields', 'instructions' ) as $key ) {
				$value = $row[ $key ] ?? '';
				if ( ! is_string( $value ) || strlen( $value ) > 3000 ) return null;
				$entry[ $key ] = sanitize_textarea_field( $value );
			}
			$departments[ (int) $id ] = $entry;
		}
		return $departments ?: null;
	}

	public static function submitted( array $options, array $input ) {
		$current = (array) ( $options['departments'] ?? array() );
		$mode = $input['vws_department_mode'] ?? 'ini';
		if ( 'visual' === $mode && is_array( $input['vws_departments'] ?? null ) ) {
			$rows = self::normalize( $input['vws_departments'], $current );
			$source = array();
			foreach ( $rows ?? array() as $id => $row ) {
				$section = array( '[' . $id . ']' );
				foreach ( $row as $key => $value ) {
					if ( ! is_scalar( $value ) || ! preg_match( '/\A[A-Za-z0-9_-]+\z/', (string) $key ) ) return self::invalid();
					$section[] = $key . '="' . str_replace( array( '\\', '"', "\r", "\n" ), array( '\\\\', '\\"', '', ' ' ), (string) $value ) . '"';
				}
				$source[] = implode( "\n", $section );
			}
			$ini = implode( "\n\n", $source );
		} elseif ( 'ini' === $mode && is_string( $input['departmentsConfig'] ?? null ) && strlen( $input['departmentsConfig'] ) <= 100000 ) {
			$ini = sanitize_textarea_field( $input['departmentsConfig'] );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The explicit validation notice replaces the parser warning.
			$parsed = @parse_ini_string( $ini, true );
			$rows = is_array( $parsed ) ? self::normalize( $parsed, $parsed ) : null;
		} else {
			return self::invalid();
		}
		if ( ! $rows ) return self::invalid();
		$result = array( 'departments' => $rows, 'departmentsConfig' => $ini, 'departmentEditorMode' => $mode );
		foreach ( self::DEFAULTS as $option ) {
			$value = $input[ $option ] ?? $options[ $option ] ?? 0;
			if ( ! is_scalar( $value ) || ! ctype_digit( (string) $value ) ) return self::invalid();
			$id = (int) $value;
			$result[ $option ] = isset( $rows[ $id ] ) && '0' === (string) $rows[ $id ]['type'] ? $id : 0;
		}
		return $result;
	}

	private static function invalid(): WP_Error {
		return new WP_Error( 'vws_departments_invalid', __( 'Review the department names, types and configuration before saving.', 'live-support-tickets' ) );
	}

	public static function editor( array $options ): void {
		$rows = (array) ( $options['departments'] ?? array() );
		$mode = ( $options['departmentEditorMode'] ?? '' ) === 'ini' ? 'ini' : 'visual';
		$types = array(
			0 => __( 'Site support', 'live-support-tickets' ),
			1 => __( 'Report content', 'live-support-tickets' ),
			2 => __( 'Contact the content owner', 'live-support-tickets' ),
			3 => __( 'Contact a user', 'live-support-tickets' ),
		);
		echo '<h3>' . esc_html__( 'Departments', 'live-support-tickets' ) . '</h3><p>';
		foreach ( array( 'visual' => __( 'Visual editor', 'live-support-tickets' ), 'ini' => __( 'INI editor', 'live-support-tickets' ) ) as $value => $label ) {
			echo '<label><input type="radio" name="vws_department_mode" value="' . esc_attr( $value ) . '"' . checked( $mode, $value, false ) . '> ' . esc_html( $label ) . '</label> ';
		}
		echo '</p><div id="vws-department-visual"><table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'ID', 'live-support-tickets' ), __( 'Name', 'live-support-tickets' ), __( 'Use', 'live-support-tickets' ), __( 'Fields separated by |', 'live-support-tickets' ), __( 'Instructions', 'live-support-tickets' ), __( 'Remove', 'live-support-tickets' ) ) as $label ) echo '<th scope="col">' . esc_html( $label ) . '</th>';
		echo '</tr></thead><tbody>';
		$extra = max( array_merge( array( 0 ), array_map( 'intval', array_keys( $rows ) ) ) ) + 1;
		foreach ( $rows + array( $extra => array() ) as $id => $row ) {
			$field = 'vws_departments[' . (int) $id . ']';
			$type = (int) ( $row['type'] ?? 0 );
			$choices = $types + array( $type => (string) $type );
			echo '<tr><td>' . esc_html( (string) $id ) . '</td><td><input aria-label="' . esc_attr__( 'Department name', 'live-support-tickets' ) . '" name="' . esc_attr( $field . '[text]' ) . '" value="' . esc_attr( $row['text'] ?? '' ) . '"></td>';
			echo '<td><select aria-label="' . esc_attr__( 'Department use', 'live-support-tickets' ) . '" name="' . esc_attr( $field . '[type]' ) . '">';
			foreach ( $choices as $key => $label ) echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( $type, $key, false ) . '>' . esc_html( $label ) . '</option>';
			echo '</select></td>';
			foreach ( array( 'fields' => __( 'Fields', 'live-support-tickets' ), 'instructions' => __( 'Instructions', 'live-support-tickets' ) ) as $key => $label ) echo '<td><textarea aria-label="' . esc_attr( $label ) . '" name="' . esc_attr( $field . '[' . $key . ']' ) . '" rows="2">' . esc_textarea( $row[ $key ] ?? '' ) . '</textarea></td>';
			echo '<td>';
			if ( $row ) echo '<input type="checkbox" aria-label="' . esc_attr__( 'Remove department', 'live-support-tickets' ) . '" name="' . esc_attr( $field . '[remove]' ) . '" value="1">';
			echo '</td></tr>';
		}
		echo '</tbody></table></div><div id="vws-department-ini"><label for="departmentsConfig">' . esc_html__( 'Department configuration', 'live-support-tickets' ) . '</label><br><textarea name="departmentsConfig" id="departmentsConfig" class="large-text code" rows="12">' . esc_textarea( $options['departmentsConfig'] ?? '' ) . '</textarea></div>';
		echo '<h4>' . esc_html__( 'Default site-support departments', 'live-support-tickets' ) . '</h4><table class="form-table"><tbody>';
		$labels = array( 'setup' => __( 'Setup and presales', 'live-support-tickets' ), 'support' => __( 'Paid account support', 'live-support-tickets' ), 'general' => __( 'General fallback', 'live-support-tickets' ) );
		foreach ( self::DEFAULTS as $kind => $option ) {
			echo '<tr><th><label for="' . esc_attr( $option ) . '">' . esc_html( $labels[ $kind ] ) . '</label></th><td><select id="' . esc_attr( $option ) . '" name="' . esc_attr( $option ) . '">';
			echo '<option value="0">' . esc_html__( 'Use the standard fallback', 'live-support-tickets' ) . '</option>';
			foreach ( $rows as $id => $row ) {
				if ( '0' === (string) $row['type'] ) echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( (int) ( $options[ $option ] ?? 0 ), $id, false ) . '>' . esc_html( $row['text'] ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table><script>(function(){const inputs=document.querySelectorAll("[name=vws_department_mode]"); const update=()=>{const visual=document.querySelector("[name=vws_department_mode]:checked").value==="visual"; document.querySelector("#vws-department-visual").hidden=!visual;document.querySelector("#vws-department-ini").hidden=visual;}; inputs.forEach(el=>el.addEventListener("change",update));update();})();</script>';
	}
}

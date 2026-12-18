<?php
/**
 * Small markup helpers so every MorasDash screen has the same structure.
 * Output is escaped here; callers pass plain text.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/payments/class-gst-states.php';

class MorasDash_UI {

	/**
	 * GST state dropdown. $selected may be a code, name or legacy typed text; it is matched to a state.
	 * When legacy text matches nothing it stays as a selected option, so saving without a choice shows the error.
	 * $with_export adds "Outside India (export)" for buyers. Escaped here.
	 */
	public static function state_select( $name, $selected = '', $with_export = true, $required = false, $id = '' ) {
		$current = MorasDash_GST_States::name( $selected );
		$out     = '<select name="' . esc_attr( $name ) . '"' . ( $id !== '' ? ' id="' . esc_attr( $id ) . '"' : '' ) . ( $required ? ' required' : '' ) . ' data-mds-state>';
		$out    .= '<option value="">' . esc_html__( 'Choose a state', 'morasdash' ) . '</option>';
		if ( $current === '' && trim( (string) $selected ) !== '' ) {
			$out .= '<option value="" selected>' . esc_html( (string) $selected ) . ' — ' . esc_html__( 'not recognised, choose again', 'morasdash' ) . '</option>';
		}
		foreach ( MorasDash_GST_States::all() as $code => $state ) {
			if ( $code === MorasDash_GST_States::OUTSIDE_INDIA && ! $with_export ) {
				continue;
			}
			$label = $code === MorasDash_GST_States::OUTSIDE_INDIA ? $state : $state . ' (' . $code . ')';
			$out  .= '<option value="' . esc_attr( $state ) . '" data-code="' . esc_attr( $code ) . '"' . selected( $current, $state, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $out . '</select>';
	}

	/** Page header: title, one-line lead, and optional action HTML (already escaped by the caller). */
	public static function head( $title, $lead = '', $actions_html = '' ) {
		echo '<header class="mds-page-head"><div class="mds-page-head__title"><h1>' . esc_html( $title ) . '</h1>';
		if ( $lead !== '' ) {
			echo '<p class="mds-page-head__lead">' . esc_html( $lead ) . '</p>';
		}
		echo '</div>';
		echo '<div class="mds-page-head__actions">' . $actions_html . self::theme_toggle() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller escapes; the toggle is escaped below.
		echo '</header>';
	}

	/** Dark and light switch. Its script is in dashboard-admin.js and the choice stays in this browser. */
	public static function theme_toggle() {
		return '<button type="button" class="button mds-theme-toggle" data-mds-theme-toggle aria-pressed="false" data-label-light="' . esc_attr__( 'Light mode', 'morasdash' ) . '" data-label-dark="' . esc_attr__( 'Dark mode', 'morasdash' ) . '"><span data-mds-theme-label>' . esc_html__( 'Light mode', 'morasdash' ) . '</span></button>';
	}

	/** Status word with a coloured dot. $tone: success, warning, danger, info or muted. */
	public static function status( $label, $tone = 'muted' ) {
		$tones = array( 'success', 'warning', 'danger', 'info', 'muted' );
		$tone  = in_array( $tone, $tones, true ) ? $tone : 'muted';
		return '<span class="mds-pill mds-pill-' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
	}

	/** A toggle that posts like a checkbox. */
	public static function switch_input( $name, $checked, $label = '' ) {
		return '<label class="mds-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . ( $checked ? ' checked' : '' ) . ' aria-label="' . esc_attr( $label ) . '"><span class="mds-switch__track" aria-hidden="true"></span></label>';
	}

	/** One setting row with a toggle. */
	public static function toggle_row( $name, $checked, $title, $help = '' ) {
		echo '<div class="mds-row"><div><p class="mds-row__title">' . esc_html( $title ) . '</p>';
		if ( $help !== '' ) {
			echo '<p class="mds-row__help">' . esc_html( $help ) . '</p>';
		}
		echo '</div><div class="mds-row__control">' . self::switch_input( $name, $checked, $title ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in switch_input.
	}

	/** Save notice used after handle_form(). */
	public static function saved_notice( $saved, $text ) {
		if ( $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}
	}

	/** One line per currency for a totals field, never added across currencies. '—' when there is nothing. */
	public static function money_lines( array $totals, $field ) {
		$lines = array();
		foreach ( $totals as $cur => $row ) {
			if ( (int) $row[ $field ] > 0 ) {
				$lines[] = MorasDash_Money::format( (int) $row[ $field ], (string) $cur );
			}
		}
		return $lines ? implode( ' / ', $lines ) : '—';
	}
}

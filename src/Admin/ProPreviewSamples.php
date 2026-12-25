<?php
/**
 * The sample pictures behind the Pro previews.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

/**
 * What each Pro preview (ProMention) shows, blurred, behind its words: a
 * mock-up of the Pro feature in the admin's own look, with made-up data.
 * Only markup: no Pro code, no real data, no controls that do anything. The
 * preview hides it from assistive technology and makes it inert.
 */
final class ProPreviewSamples {

	/**
	 * A preview's picture.
	 *
	 * @param string $id One of ProMention::IDS.
	 * @return string HTML, escaped.
	 */
	public static function html( string $id ): string {
		switch ( $id ) {
			case 'shop':
				return self::table(
					array( __( 'Kind of page', 'accessus' ), __( 'Pages', 'accessus' ), __( 'Issues', 'accessus' ) ),
					array(
						array( __( 'Products', 'accessus' ), '128', '42' ),
						array( __( 'Shop, cart and checkout', 'accessus' ), '4', '9' ),
						array( __( 'Categories and tags', 'accessus' ), '23', '6' ),
						array( __( 'Archives', 'accessus' ), '12', '3' ),
					)
				);
			case 'history':
				return self::chart( array( 64, 58, 61, 49, 44, 37, 31, 26, 22, 15 ), array( 12, 11, 12, 9, 7, 6, 4, 4, 3, 1 ) );
			case 'monitoring':
				return self::rows(
					array(
						array( __( 'Last round', 'accessus' ), __( '12 minutes ago', 'accessus' ) ),
						array( __( 'Pages changed', 'accessus' ), '3' ),
						array( __( 'Possible new issues', 'accessus' ), '2' ),
						array( __( 'Next round', 'accessus' ), __( 'in 48 minutes', 'accessus' ) ),
					)
				);
			case 'downloads':
				return '<p class="accessus-pro-sample-buttons"><span class="button">' . esc_html__( 'Download as CSV', 'accessus' ) . '</span> <span class="button">' . esc_html__( 'Download as JSON', 'accessus' ) . '</span></p>'
					. self::table(
						array( __( 'Issue', 'accessus' ), __( 'Severity', 'accessus' ), __( 'Pages', 'accessus' ) ),
						array(
							array( __( 'Image without alternative text', 'accessus' ), __( 'Critical', 'accessus' ), '14' ),
							array( __( 'Low contrast text', 'accessus' ), __( 'High', 'accessus' ), '9' ),
							array( __( 'Link without a name', 'accessus' ), __( 'High', 'accessus' ), '5' ),
						)
					);
			case 'fixes':
				return self::toggles(
					array(
						__( 'Tab order', 'accessus' ),
						__( 'Form labels', 'accessus' ),
						__( 'Underlined links', 'accessus' ),
						__( 'Empty searches', 'accessus' ),
						__( '“Read more” links', 'accessus' ),
						__( 'Autoplaying media', 'accessus' ),
						__( 'Document links', 'accessus' ),
						__( 'Page titles', 'accessus' ),
						__( 'Repeated tooltips', 'accessus' ),
					)
				);
			case 'statement':
				return '<p class="accessus-pro-sample-tabs"><span class="is-current">English</span><span>Deutsch</span><span>Français</span><span>Português</span></p>'
					. self::rows(
						array(
							array( __( 'Version 4', 'accessus' ), __( 'Published', 'accessus' ) ),
							array( __( 'What changed', 'accessus' ), __( '3 problems fixed, 1 new', 'accessus' ) ),
							array( __( 'Review', 'accessus' ), __( 'Up to date', 'accessus' ) ),
						)
					);
			case 'inbox':
				return self::table(
					array( __( 'Request', 'accessus' ), __( 'Status', 'accessus' ), __( 'Handled by', 'accessus' ), __( 'Reply by', 'accessus' ) ),
					array(
						array( __( 'The menu doesn’t open with a keyboard', 'accessus' ), __( 'In progress', 'accessus' ), 'Ana', __( 'Friday', 'accessus' ) ),
						array( __( 'Please send the menu as text', 'accessus' ), __( 'New', 'accessus' ), 'Tomás', __( 'Monday', 'accessus' ) ),
						array( __( 'Video without captions', 'accessus' ), __( 'Answered', 'accessus' ), 'Ana', '–' ),
					)
				);
			case 'roles':
				return self::table(
					array( __( 'Role', 'accessus' ), __( 'Scan', 'accessus' ), __( 'Fix', 'accessus' ), __( 'Feedback', 'accessus' ) ),
					array(
						array( __( 'Editor', 'accessus' ), '✓', '✓', '–' ),
						array( __( 'Author', 'accessus' ), '✓', '–', '–' ),
						array( __( 'Shop manager', 'accessus' ), '–', '–', '✓' ),
					)
				) . self::toggles( array( __( 'Remove the plugin’s credit', 'accessus' ) ) );
			case 'speed':
				return self::table(
					array( __( 'Page', 'accessus' ), __( 'Score', 'accessus' ), __( 'Largest paint', 'accessus' ) ),
					array(
						array( '/shop/', '74', '2.1 s' ),
						array( '/contact/', '96', '0.9 s' ),
						array( '/blog/', '88', '1.4 s' ),
					)
				) . self::chart( array( 62, 66, 71, 70, 78, 84, 88 ), array() );
		}
		return '';
	}

	/**
	 * A table.
	 *
	 * @param string[]   $head Column headings.
	 * @param string[][] $rows Rows of cells.
	 * @return string
	 */
	private static function table( array $head, array $rows ): string {
		$html = '<table class="widefat striped accessus-pro-sample-table"><thead><tr>';
		foreach ( $head as $cell ) {
			$html .= '<th>' . esc_html( $cell ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr>';
			foreach ( $row as $cell ) {
				$html .= '<td>' . esc_html( $cell ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * Label and value rows.
	 *
	 * @param string[][] $rows Label, value.
	 * @return string
	 */
	private static function rows( array $rows ): string {
		$html = '<dl class="accessus-pro-sample-rows">';
		foreach ( $rows as list( $label, $value ) ) {
			$html .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
		}
		return $html . '</dl>';
	}

	/**
	 * Switches that are on.
	 *
	 * @param string[] $labels Labels.
	 * @return string
	 */
	private static function toggles( array $labels ): string {
		$html = '<ul class="accessus-pro-sample-toggles">';
		foreach ( $labels as $label ) {
			$html .= '<li><span class="accessus-pro-sample-switch"></span>' . esc_html( $label ) . '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * A line chart, one or two series, as SVG.
	 *
	 * @param int[] $first  Values.
	 * @param int[] $second Values, drawn dashed; empty for none.
	 * @return string
	 */
	private static function chart( array $first, array $second ): string {
		$max  = max( 1, max( array_merge( $first, $second ) ) );
		$line = static function ( array $values ) use ( $max ): string {
			$points = array();
			$count  = count( $values );
			foreach ( array_values( $values ) as $i => $value ) {
				$points[] = round( 20 + ( $i / max( 1, $count - 1 ) ) * 600, 1 ) . ',' . round( 150 - ( $value / $max ) * 130, 1 );
			}
			return esc_attr( implode( ' ', $points ) );
		};
		$svg  = '<svg class="accessus-pro-sample-chart" viewBox="0 0 640 160" focusable="false">';
		foreach ( array( 20, 63, 106, 150 ) as $y ) {
			$svg .= '<line x1="20" x2="620" y1="' . $y . '" y2="' . $y . '"/>';
		}
		$svg .= '<polyline class="is-first" points="' . $line( $first ) . '"/>';
		if ( $second ) {
			$svg .= '<polyline class="is-second" points="' . $line( $second ) . '"/>';
		}
		return $svg . '</svg>';
	}
}

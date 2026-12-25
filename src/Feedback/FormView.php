<?php
/**
 * The feedback form's HTML.
 *
 * @package Accessus
 */

namespace Accessus\Feedback;

/**
 * Writes the feedback form (M3-10), which works without JavaScript.
 *
 * - **Labels** on every field; required ones say so in the label, and hints
 *   are tied to their fields with aria-describedby.
 * - **After sending**, the page shows the result above the form: a
 *   confirmation with the reference and the due date, or a summary of the
 *   errors with a link to each field. The form's action ends with the
 *   result's fragment, so the page opens there; the small script also moves
 *   the focus to it. Each field with an error says what's wrong, and is
 *   marked aria-invalid.
 * - **No CAPTCHA:** the honeypot field is hidden from everyone, and its
 *   label says to leave it empty, should anyone ever reach it.
 */
final class FormView {

	/** The form's element ID; the result's fragment. */
	public const ID = 'accessus-feedback';

	/**
	 * The form.
	 *
	 * @param array{state: string, id: int, due_at: string, errors: array<string, string>, values: array<string, string>}|null $result The sent form's result, or null.
	 * @param string                                                                                                           $page   The default page address.
	 * @param string                                                                                                           $action Where the form is sent.
	 * @return string
	 */
	public static function render( ?array $result, string $page, string $action ): string {
		$state  = null === $result ? 'none' : $result['state'];
		$errors = null === $result || 'sent' === $state ? array() : $result['errors'];
		$values = 'invalid' === $state || 'refused' === $state ? $result['values'] : array();
		$values = $values + array(
			'name'    => '',
			'contact' => '',
			'page'    => $page,
			'message' => '',
			'format'  => '',
		);

		$html = '<div class="accessus-feedback" id="' . esc_attr( self::ID ) . '">';
		if ( 'sent' === $state ) {
			$html .= self::sent( (int) $result['id'], (string) $result['due_at'] );
		} elseif ( $errors ) {
			$html .= self::summary( $errors );
		}

		// The result's fragment: the browser moves the focus to it after
		// sending, with or without JavaScript.
		$html .= '<form class="accessus-feedback__form" method="post" action="' . esc_url( $action . '#' . self::ID . '-result' ) . '" novalidate>';
		$html .= '<p class="accessus-feedback__intro">' . esc_html__( 'Tell us about a problem with the accessibility of this site, or ask for its content in another format.', 'accessus' ) . '</p>';
		$html .= self::input( 'name', __( 'Your name (optional)', 'accessus' ), '', $values['name'], $errors, array( 'autocomplete' => 'name' ) );
		$html .= self::input(
			'contact',
			__( 'Email address or phone number (required)', 'accessus' ),
			__( 'We use it only to reply to you.', 'accessus' ),
			$values['contact'],
			$errors,
			array(
				'autocomplete'  => 'email',
				'required'      => 'required',
				'aria-required' => 'true',
			)
		);
		$html .= self::input(
			'page',
			__( 'The page with the problem (optional)', 'accessus' ),
			__( 'Its web address. We’ve filled in this page; change it if the problem is on another one.', 'accessus' ),
			$values['page'],
			$errors,
			array(
				'type'      => 'url',
				'inputmode' => 'url',
			)
		);
		$html .= self::textarea( $values['message'], $errors );
		$html .= self::select( $values['format'], $errors );

		// The honeypot: not shown to anyone, or read out, or reached with a
		// keyboard. Bots that fill in every field in the HTML fill it in.
		$html .= '<div class="accessus-feedback__extra" hidden style="display:none">';
		$html .= '<label for="accessus-feedback-website">' . esc_html__( 'Leave this field empty', 'accessus' ) . '</label>';
		$html .= '<input type="text" id="accessus-feedback-website" name="' . esc_attr( Submission::HONEYPOT ) . '" value="" tabindex="-1" autocomplete="off">';
		$html .= '</div>';

		$html .= '<input type="hidden" name="' . esc_attr( Submission::FLAG ) . '" value="1">';
		$html .= '<p class="accessus-feedback__actions"><button type="submit" class="accessus-feedback__submit wp-element-button">' . esc_html__( 'Send request', 'accessus' ) . '</button></p>';
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * The confirmation.
	 *
	 * @param int    $id     Request ID; 0 for the honeypot.
	 * @param string $due_at Due date, UTC.
	 * @return string
	 */
	private static function sent( int $id, string $due_at ): string {
		$html  = '<div class="accessus-feedback__result accessus-feedback__result--sent" id="' . esc_attr( self::ID ) . '-result" tabindex="-1"><div role="status">';
		$html .= '<h2>' . esc_html__( 'Thank you, your request was sent', 'accessus' ) . '</h2>';
		if ( $id > 0 ) {
			$html .= '<p>' . esc_html(
				sprintf(
					/* translators: 1: the request's reference, e.g. "Request 12", 2: a date. */
					__( 'Its reference is %1$s. We aim to reply by %2$s.', 'accessus' ),
					Labels::reference( $id ),
					Labels::when( $due_at, false )
				)
			) . '</p>';
		}
		return $html . '</div></div>';
	}

	/**
	 * The error summary, with a link to each field.
	 *
	 * @param array<string, string> $errors Field key => message; 'form' for the whole form.
	 * @return string
	 */
	private static function summary( array $errors ): string {
		$html  = '<div class="accessus-feedback__result accessus-feedback__result--errors" id="' . esc_attr( self::ID ) . '-result" tabindex="-1"><div role="alert">';
		$html .= '<h2>' . esc_html__( 'Your request wasn’t sent', 'accessus' ) . '</h2>';
		if ( isset( $errors['form'] ) ) {
			$html .= '<p>' . esc_html( $errors['form'] ) . '</p>';
		}
		$fields = array_diff_key( $errors, array( 'form' => true ) );
		if ( $fields ) {
			$html .= '<ul>';
			foreach ( $fields as $field => $message ) {
				$html .= '<li><a href="#' . esc_attr( self::field_id( $field ) ) . '">' . esc_html( $message ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		return $html . '</div></div>';
	}

	/**
	 * A text field.
	 *
	 * @param string                $field   Field key.
	 * @param string                $label   Label.
	 * @param string                $hint    Hint, or ''.
	 * @param string                $value   Value.
	 * @param array<string, string> $errors  Errors.
	 * @param array<string, string> $attrs   More attributes.
	 * @return string
	 */
	private static function input( string $field, string $label, string $hint, string $value, array $errors, array $attrs ): string {
		$attrs += array( 'type' => 'text' );
		$html   = self::open( $field, $label, $hint, $errors );
		$html  .= '<input id="' . esc_attr( self::field_id( $field ) ) . '" name="' . esc_attr( Submission::FIELDS[ $field ] ) . '" value="' . esc_attr( $value ) . '"' . self::attributes( $field, $hint, $errors, $attrs ) . '>';
		return $html . '</div>';
	}

	/**
	 * The message.
	 *
	 * @param string                $value  Value.
	 * @param array<string, string> $errors Errors.
	 * @return string
	 */
	private static function textarea( string $value, array $errors ): string {
		$hint  = __( 'What were you trying to do, and what happened? If you need content in another format, say which content.', 'accessus' );
		$html  = self::open( 'message', __( 'Your message (required)', 'accessus' ), $hint, $errors );
		$html .= '<textarea id="' . esc_attr( self::field_id( 'message' ) ) . '" name="' . esc_attr( Submission::FIELDS['message'] ) . '" rows="6"' . self::attributes(
			'message',
			$hint,
			$errors,
			array(
				'required'      => 'required',
				'aria-required' => 'true',
			)
		) . '>' . esc_textarea( $value ) . '</textarea>';
		return $html . '</div>';
	}

	/**
	 * The preferred format.
	 *
	 * @param string                $value  Value.
	 * @param array<string, string> $errors Errors.
	 * @return string
	 */
	private static function select( string $value, array $errors ): string {
		$hint  = __( 'If you can’t use part of the site, we can give you its content in another way.', 'accessus' );
		$html  = self::open( 'format', __( 'Format you’d like it in (optional)', 'accessus' ), $hint, $errors );
		$html .= '<select id="' . esc_attr( self::field_id( 'format' ) ) . '" name="' . esc_attr( Submission::FIELDS['format'] ) . '"' . self::attributes( 'format', $hint, $errors, array() ) . '>';
		foreach ( Labels::formats() as $format => $label ) {
			$html .= '<option value="' . esc_attr( $format ) . '"' . selected( $value, $format, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select>';
		return $html . '</div>';
	}

	/**
	 * A field's wrapper, label, hint and error.
	 *
	 * @param string                $field  Field key.
	 * @param string                $label  Label.
	 * @param string                $hint   Hint, or ''.
	 * @param array<string, string> $errors Errors.
	 * @return string
	 */
	private static function open( string $field, string $label, string $hint, array $errors ): string {
		$id    = self::field_id( $field );
		$html  = '<div class="accessus-feedback__field' . ( isset( $errors[ $field ] ) ? ' accessus-feedback__field--error' : '' ) . '">';
		$html .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( '' !== $hint ) {
			$html .= '<p class="accessus-feedback__hint" id="' . esc_attr( $id ) . '-hint">' . esc_html( $hint ) . '</p>';
		}
		if ( isset( $errors[ $field ] ) ) {
			$html .= '<p class="accessus-feedback__error" id="' . esc_attr( $id ) . '-error"><span class="screen-reader-text">' . esc_html__( 'Error:', 'accessus' ) . ' </span>' . esc_html( $errors[ $field ] ) . '</p>';
		}
		return $html;
	}

	/**
	 * A control's attributes: what describes it, whether it's invalid, and the rest.
	 *
	 * @param string                $field  Field key.
	 * @param string                $hint   Hint, or ''.
	 * @param array<string, string> $errors Errors.
	 * @param array<string, string> $attrs  More attributes.
	 * @return string
	 */
	private static function attributes( string $field, string $hint, array $errors, array $attrs ): string {
		$id          = self::field_id( $field );
		$described   = array();
		$described[] = '' !== $hint ? $id . '-hint' : '';
		$described[] = isset( $errors[ $field ] ) ? $id . '-error' : '';
		$described   = array_filter( $described );
		if ( $described ) {
			$attrs['aria-describedby'] = implode( ' ', $described );
		}
		if ( isset( $errors[ $field ] ) ) {
			$attrs['aria-invalid'] = 'true';
		}
		$html = '';
		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		return $html;
	}

	/**
	 * A field's element ID.
	 *
	 * @param string $field Field key.
	 * @return string
	 */
	public static function field_id( string $field ): string {
		return self::ID . '-' . $field;
	}
}

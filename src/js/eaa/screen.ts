/**
 * The EAA Center: the scoping wizard (M3-02), then the statement editor
 * (M3-05, StatementEditor). The wizard: "Does the EAA apply to me?",
 * one question per step, then the result with its reasons, the disclaimer
 * and the answers, each of which can be changed.
 *
 * - **Focus:** each new step, and the result, moves the focus to its
 *   heading. The first step on opening the screen doesn't, so the page
 *   reads from the top.
 * - **Errors:** "Next" without an answer shows the error in the question's
 *   group, tied to it with aria-describedby, moves the focus to the first
 *   answer and announces the error.
 * - **Answers** are kept on the screen until the last question, then stored
 *   with the result (POST /scoping). The decision table is on the server.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { RestError } from '../scanner/rest';
import { h } from '../shared/dom';
import type { Answers, EaaApi, Question, Scoping } from './api';
import { StatementEditor } from './statement';

export const ROOT_ID = 'accessus-eaa-app';

export interface EaaDeps {
	api: EaaApi;
	/** Asks to confirm "Fully compliant" (window.confirm). */
	confirm?: ( message: string ) => boolean;
	/** Milliseconds after the last change before the statement is saved. */
	delay?: number;
	/** The statement's language to open first. */
	lang?: string;
}

/**
 * The questions asked for these answers: the turnover question is left out
 * when the staff answer rules out a micro-enterprise (Statement\Scoping).
 *
 * @param questions Every question.
 * @param answers   Answers so far.
 * @return The questions to ask, in order.
 */
export function asked( questions: Question[], answers: Answers ): Question[] {
	return questions.filter(
		( question ) =>
			! ( question.id === 'finances' && answers.staff === '10_or_more' )
	);
}

/**
 * Whether a question has an answer.
 *
 * @param question Question.
 * @param answers  Answers.
 * @return Whether it has.
 */
export function answered( question: Question, answers: Answers ): boolean {
	const answer = answers[ question.id ];
	return Array.isArray( answer ) ? answer.length > 0 : !! answer;
}

/**
 * The answers, in words.
 *
 * @param question Question.
 * @param answers  Answers.
 * @return Text.
 */
export function answerText( question: Question, answers: Answers ): string {
	const given = ( [] as string[] ).concat( answers[ question.id ] ?? [] );
	return question.answers
		.filter( ( answer ) => given.includes( answer.id ) )
		.map( ( answer ) => answer.text )
		.join( ', ' );
}

export class EaaScreen {
	/** Resolves once the screen is shown. */
	public readonly ready: Promise< void >;

	private readonly doc: Document;

	private readonly deps: EaaDeps;

	private readonly announce: HTMLElement;

	private readonly error: HTMLElement;

	private readonly body: HTMLElement;

	/** The statement editor, below the wizard (M3-05). */
	public readonly statement: StatementEditor;

	private data: Scoping | null = null;

	/** Answers being given, before they're stored. */
	private answers: Answers = {};

	constructor( root: HTMLElement, deps: EaaDeps ) {
		this.doc = root.ownerDocument;
		this.deps = deps;
		this.announce = h( this.doc, 'div', {
			role: 'status',
			'aria-live': 'polite',
			class: 'screen-reader-text',
		} );
		this.error = h( this.doc, 'div', {
			class: 'notice notice-error inline',
			hidden: true,
		} );
		this.body = h( this.doc, 'div', {} );
		const statement = h( this.doc, 'div', {} );
		root.replaceChildren(
			h(
				this.doc,
				'div',
				{ class: 'accessus-eaa' },
				this.announce,
				this.error,
				this.body,
				statement
			)
		);
		this.statement = new StatementEditor( statement, {
			api: deps.api,
			confirm: deps.confirm ?? ( () => true ),
			delay: deps.delay,
			lang: deps.lang,
		} );
		this.ready = Promise.all( [ this.load(), this.statement.ready ] ).then(
			() => undefined
		);
	}

	/**
	 * Load the wizard and show the result, or the first question.
	 */
	private async load(): Promise< void > {
		this.body.setAttribute( 'aria-busy', 'true' );
		try {
			this.data = await this.deps.api.scoping();
			this.answers = { ...( this.data.answers ?? {} ) };
			if ( this.data.outcome ) {
				this.showResult( false );
			} else {
				this.showStep( 0, false );
			}
		} catch ( error ) {
			this.fail( error );
		} finally {
			this.body.removeAttribute( 'aria-busy' );
		}
	}

	/**
	 * Show and announce an error.
	 *
	 * @param error What went wrong.
	 */
	private fail( error: unknown ): void {
		const message =
			error instanceof Error && error.message
				? error.message
				: __( 'The EAA Center could not be loaded.', 'accessus' );
		this.error.replaceChildren( h( this.doc, 'p', {}, message ) );
		this.error.hidden = false;
		this.say( message );
	}

	/**
	 * Announce a message, emptying the region first so repeats are read.
	 *
	 * @param message Text.
	 */
	private say( message: string ): void {
		this.announce.textContent = '';
		this.announce.textContent = message;
	}

	/**
	 * The wizard's section: its heading and its content.
	 *
	 * @param content What's in it.
	 */
	private section( ...content: Node[] ): void {
		const { doc } = this;
		this.body.replaceChildren(
			h(
				doc,
				'section',
				{
					class: 'accessus-eaa-section',
					'aria-labelledby': 'accessus-eaa-scoping-title',
				},
				h(
					doc,
					'h2',
					{ id: 'accessus-eaa-scoping-title' },
					__(
						'Does the European Accessibility Act apply to you?',
						'accessus'
					)
				),
				...content
			)
		);
	}

	/**
	 * Show a question.
	 *
	 * @param index      Its place among the questions asked.
	 * @param focus      Whether to move the focus to it.
	 * @param errorText  An error to show, if any.
	 * @param returnable Whether Back on the first question returns to the result.
	 */
	private showStep(
		index: number,
		focus = true,
		errorText = '',
		returnable = false
	): void {
		const { doc } = this;
		const questions = asked( this.data!.questions, this.answers );
		const question = questions[ index ];
		const id = `accessus-eaa-q-${ question.id }`;
		const described = [
			question.help ? `${ id }-help` : '',
			errorText ? `${ id }-error` : '',
		]
			.filter( Boolean )
			.join( ' ' );
		const given = ( [] as string[] ).concat(
			this.answers[ question.id ] ?? []
		);
		const inputs = question.answers.map( ( answer ) => {
			const input = h( doc, 'input', {
				type: question.multiple ? 'checkbox' : 'radio',
				name: question.id,
				id: `${ id }-${ answer.id }`,
				value: answer.id,
				'aria-invalid': errorText ? 'true' : undefined,
			} );
			input.checked = given.includes( answer.id );
			return input;
		} );
		const heading = h(
			doc,
			'h3',
			{ class: 'accessus-eaa-question', tabindex: '-1' },
			question.text
		);
		const last = index === questions.length - 1;
		const back = h(
			doc,
			'button',
			{ type: 'button', class: 'button' },
			__( 'Back', 'accessus' )
		);
		const form = h(
			doc,
			'form',
			{ class: 'accessus-eaa-step', novalidate: true },
			h(
				doc,
				'p',
				{ class: 'accessus-eaa-progress' },
				sprintf(
					/* translators: 1: this question's number, 2: number of questions. */
					__( 'Question %1$d of %2$d', 'accessus' ),
					index + 1,
					questions.length
				)
			),
			h(
				doc,
				'fieldset',
				{ 'aria-describedby': described || undefined },
				h( doc, 'legend', {}, heading ),
				...( question.help
					? [ h( doc, 'p', { id: `${ id }-help` }, question.help ) ]
					: [] ),
				...( errorText
					? [
							h(
								doc,
								'p',
								{
									id: `${ id }-error`,
									class: 'accessus-eaa-error',
								},
								h(
									doc,
									'span',
									{ class: 'screen-reader-text' },
									__( 'Error:', 'accessus' ) + ' '
								),
								errorText
							),
						]
					: [] ),
				...inputs.map( ( input, i ) =>
					h(
						doc,
						'div',
						{ class: 'accessus-eaa-option' },
						input,
						h(
							doc,
							'label',
							{ for: input.id },
							question.answers[ i ].text
						)
					)
				)
			),
			h(
				doc,
				'p',
				{},
				...( index > 0 || returnable ? [ back, ' ' ] : [] ),
				h(
					doc,
					'button',
					{ type: 'submit', class: 'button button-primary' },
					last
						? __( 'Show the result', 'accessus' )
						: __( 'Next', 'accessus' )
				)
			)
		);
		back.addEventListener( 'click', () => {
			this.keep( question, inputs );
			if ( index > 0 ) {
				this.showStep( index - 1, true, '', returnable );
			} else {
				this.answers = { ...( this.data!.answers ?? {} ) };
				this.showResult( true );
			}
		} );
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			this.keep( question, inputs );
			if ( ! answered( question, this.answers ) ) {
				const message = question.multiple
					? __( 'Choose at least one answer.', 'accessus' )
					: __( 'Choose an answer.', 'accessus' );
				this.showStep( index, false, message, returnable );
				this.body
					.querySelector< HTMLInputElement >( 'fieldset input' )!
					.focus();
				this.say( message );
				return;
			}
			const next = this.nextUnanswered( index + 1, returnable );
			if ( next < 0 ) {
				void this.save();
			} else {
				this.showStep( next, true, '', returnable );
			}
		} );
		this.section( form );
		if ( focus ) {
			heading.focus();
		}
	}

	/**
	 * Keep what's checked on a step.
	 *
	 * @param question The step's question.
	 * @param inputs   Its inputs.
	 */
	private keep( question: Question, inputs: HTMLInputElement[] ): void {
		const checked = inputs
			.filter( ( input ) => input.checked )
			.map( ( input ) => input.value );
		this.answers[ question.id ] = question.multiple
			? checked
			: ( checked[ 0 ] ?? '' );
	}

	/**
	 * The next question to show from a place: the next one, or, when changing
	 * one answer, the next one without an answer.
	 *
	 * @param from     First place to look.
	 * @param changing Whether one answer is being changed.
	 * @return Its place, or -1 when all are answered.
	 */
	private nextUnanswered( from: number, changing: boolean ): number {
		const questions = asked( this.data!.questions, this.answers );
		for ( let i = from; i < questions.length; i++ ) {
			if ( ! changing || ! answered( questions[ i ], this.answers ) ) {
				return i;
			}
		}
		return -1;
	}

	/**
	 * Store the answers and show the result, or go back to a question the
	 * server says is wrong.
	 */
	private async save(): Promise< void > {
		this.error.hidden = true;
		const questions = asked( this.data!.questions, this.answers );
		const answers = Object.fromEntries(
			questions.map( ( question ) => [
				question.id,
				this.answers[ question.id ],
			] )
		);
		this.body.setAttribute( 'aria-busy', 'true' );
		try {
			this.data = await this.deps.api.saveScoping( answers );
			this.answers = { ...( this.data.answers ?? {} ) };
			this.showResult( true );
		} catch ( error ) {
			const errors = (
				( error instanceof RestError ? error.body : null ) as {
					data?: { errors?: Record< string, string > };
				} | null
			 )?.data?.errors;
			const wrong = errors
				? questions.findIndex( ( question ) => errors[ question.id ] )
				: -1;
			if ( wrong >= 0 ) {
				this.showStep( wrong, true, errors![ questions[ wrong ].id ] );
				this.say( errors![ questions[ wrong ].id ] );
			} else {
				this.fail( error );
			}
		} finally {
			this.body.removeAttribute( 'aria-busy' );
		}
	}

	/**
	 * Show the result, its reasons, the disclaimer and the answers.
	 *
	 * @param focus Whether to move the focus to it.
	 */
	private showResult( focus: boolean ): void {
		const { doc } = this;
		const data = this.data!;
		const outcome = data.outcome!;
		const heading = h(
			doc,
			'h3',
			{ class: 'accessus-eaa-result-title', tabindex: '-1' },
			outcome.title
		);
		const questions = asked( data.questions, this.answers );
		const again = h(
			doc,
			'button',
			{ type: 'button', class: 'button' },
			__( 'Answer the questions again', 'accessus' )
		);
		again.addEventListener( 'click', () => {
			this.answers = {};
			this.showStep( 0, true, '', true );
		} );
		this.section(
			heading,
			h( doc, 'p', {}, outcome.text ),
			h( doc, 'h4', {}, __( 'Why', 'accessus' ) ),
			h(
				doc,
				'ul',
				{},
				...outcome.reasons.map( ( reason ) =>
					h( doc, 'li', {}, reason )
				)
			),
			h(
				doc,
				'p',
				{ class: 'accessus-eaa-disclaimer' },
				data.disclaimer
			),
			h( doc, 'h4', {}, __( 'Your answers', 'accessus' ) ),
			h(
				doc,
				'dl',
				{ class: 'accessus-eaa-answers' },
				...questions.flatMap( ( question, index ) => {
					const change = h(
						doc,
						'button',
						{ type: 'button', class: 'button-link' },
						__( 'Change', 'accessus' ),
						h(
							doc,
							'span',
							{ class: 'screen-reader-text' },
							' ' +
								sprintf(
									/* translators: %s: a question. */
									__( 'the answer to “%s”', 'accessus' ),
									question.text
								)
						)
					);
					change.addEventListener( 'click', () =>
						this.showStep( index, true, '', true )
					);
					return [
						h( doc, 'dt', {}, question.text ),
						h(
							doc,
							'dd',
							{},
							answerText( question, this.answers ) + ' ',
							change
						),
					];
				} )
			),
			h( doc, 'p', {}, again )
		);
		if ( focus ) {
			heading.focus();
		}
	}
}

/**
 * Start the screen in its root element.
 *
 * @param doc  Document.
 * @param deps Dependencies.
 * @return The screen, or null without its root.
 */
export function initEaa( doc: Document, deps: EaaDeps ): EaaScreen | null {
	const root = doc.getElementById( ROOT_ID );
	return root ? new EaaScreen( root, deps ) : null;
}

/**
 * Framework for the plugin's custom axe-core rules.
 *
 * A custom rule is a selector, an optional matches() filter and an evaluate()
 * that returns true (pass), false (fail) or undefined (needs review). Each is
 * registered with axe.configure() as one rule plus one check, both named
 * "accessus-<name>". Map it to a registry rule by listing that ID in the rule's
 * "axe" field in rules/<id>.json.
 */

/**
 * External dependencies
 */
import axe from 'axe-core';

/**
 * Internal dependencies
 */
import { CUSTOM_PREFIX } from '../constants';
import type { IssueDetails } from '../types';

/** axe-core virtual node (only the parts the rules use). */
export interface VirtualNode {
	actualNode: Element;
}

export interface CustomRule {
	/** axe rule ID; must start with CUSTOM_PREFIX. */
	id: string;
	/** One-line description for developers. */
	description: string;
	/** CSS selector for candidate elements. */
	selector: string;
	/** Further filter for candidates; return false to skip the element. */
	matches?: ( node: Element, virtualNode: VirtualNode ) => boolean;
	/**
	 * Skip elements hidden with CSS (display:none, visibility:hidden). Default
	 * true. Media and slider rules set false: a video in a closed tab or a
	 * slide waiting for JavaScript is still content.
	 */
	excludeHidden?: boolean;
	/** True = pass, false = fail, undefined = cannot decide (needs review). */
	evaluate: (
		node: Element,
		virtualNode: VirtualNode
	) => boolean | undefined;
	/**
	 * Measured values to store with a reported element (e.g. its font size).
	 * Called only when evaluate() doesn't pass.
	 */
	details?: ( node: Element ) => IssueDetails | null;
}

/**
 * Accessible name of an element, computed by axe-core. Includes
 * visually-hidden (screen reader only) text. Only valid during axe.run().
 *
 * @param el Element.
 * @return Trimmed name, or "" when there is none.
 */
export function accessibleName( el: Element ): string {
	const virtualNode = (
		axe.utils as unknown as {
			getNodeFromTree: ( node: Element ) => unknown;
		}
	 ).getNodeFromTree( el );
	if ( ! virtualNode ) {
		return '';
	}
	const text = (
		axe.commons.text as unknown as {
			accessibleTextVirtual: ( node: unknown ) => string;
		}
	 ).accessibleTextVirtual( virtualNode );
	return ( text ?? '' ).replace( /\s+/g, ' ' ).trim();
}

/**
 * Register custom rules with axe-core. Idempotent per rule set.
 *
 * @param rules Custom rules.
 */
export function configureCustomRules( rules: readonly CustomRule[] ): void {
	for ( const rule of rules ) {
		if ( ! rule.id.startsWith( CUSTOM_PREFIX ) ) {
			throw new Error(
				`Custom rule "${ rule.id }" must start with "${ CUSTOM_PREFIX }".`
			);
		}
	}

	axe.configure( {
		checks: rules.map( ( rule ) => ( {
			id: `${ rule.id }-check`,
			evaluate(
				this: { data: ( data: unknown ) => void },
				node: Element,
				_options: unknown,
				virtualNode: unknown
			) {
				const result = rule.evaluate(
					node,
					virtualNode as VirtualNode
				);
				if ( result !== true && rule.details ) {
					const details = rule.details( node );
					if ( details ) {
						this.data( details );
					}
				}
				return result;
			},
		} ) ),
		rules: rules.map( ( rule ) => ( {
			id: rule.id,
			selector: rule.selector,
			matches: rule.matches
				? ( node: Element, virtualNode: unknown ) =>
						rule.matches!( node, virtualNode as VirtualNode )
				: undefined,
			excludeHidden: rule.excludeHidden ?? true,
			tags: [ 'accessus' ],
			metadata: { description: rule.description, help: rule.description },
			all: [],
			any: [ `${ rule.id }-check` ],
			none: [],
		} ) ),
	} as unknown as axe.Spec );
}

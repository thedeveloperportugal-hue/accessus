/**
 * The speed score, from 0 to 100, after Lighthouse's method: each metric
 * scored on a log-normal curve (its p10 and median from real sites), then a
 * weighted average. Lighthouse's Speed Index needs screenshots, so its weight
 * goes to the paints. The curves are Lighthouse's desktop ones: the check runs
 * at desktop width with no slowed-down network or CPU.
 */

/** A metric's curve: the value scoring 0.9, and the one scoring 0.5. */
export interface Curve {
	p10: number;
	median: number;
}

/** Curves and weights of the metrics in the score. */
export const SCORED: Record<
	'fcp' | 'lcp' | 'tbt' | 'cls',
	Curve & { weight: number }
> = {
	fcp: { p10: 934, median: 1600, weight: 15 },
	lcp: { p10: 1200, median: 2400, weight: 30 },
	tbt: { p10: 150, median: 350, weight: 30 },
	cls: { p10: 0.1, median: 0.25, weight: 25 },
};

/**
 * The error function (Abramowitz and Stegun 7.1.26, as Lighthouse uses).
 *
 * @param x Value.
 * @return erf(x).
 */
export function erf( x: number ): number {
	const sign = Math.sign( x );
	const value = Math.abs( x );
	const t = 1 / ( 1 + 0.3275911 * value );
	const y =
		t *
		( 0.254829592 +
			t *
				( -0.284496736 +
					t *
						( 1.421413741 +
							t * ( -1.453152027 + t * 1.061405429 ) ) ) );
	return sign * ( 1 - y * Math.exp( -value * value ) );
}

/**
 * A metric's score on its curve.
 *
 * @param curve Curve.
 * @param value Value.
 * @return From 0 to 1.
 */
export function logNormalScore( curve: Curve, value: number ): number {
	if ( value <= 0 ) {
		return 1;
	}
	const standardized =
		( Math.log( Math.max( Number.MIN_VALUE, value / curve.median ) ) *
			0.9061938024368232 ) /
		-Math.log( Math.max( Number.MIN_VALUE, curve.p10 / curve.median ) );
	const score = ( 1 - erf( standardized ) ) / 2;
	return Math.min( 1, Math.max( 0, score ) );
}

/**
 * The page's score, from the metrics it has: a missing one's weight is left
 * out.
 *
 * @param metrics Values by metric; null or absent when not measured.
 * @return From 0 to 100, or null when none was measured.
 */
export function speedScore(
	metrics: Partial< Record< keyof typeof SCORED, number | null > >
): number | null {
	let total = 0;
	let weights = 0;
	for ( const [ key, curve ] of Object.entries( SCORED ) ) {
		const value = metrics[ key as keyof typeof SCORED ];
		if ( typeof value !== 'number' || ! Number.isFinite( value ) ) {
			continue;
		}
		total += logNormalScore( curve, value ) * curve.weight;
		weights += curve.weight;
	}
	return weights > 0 ? Math.round( ( total / weights ) * 100 ) : null;
}

/** How a figure rates: good, needs work, poor. */
export type Rating = 'good' | 'average' | 'poor';

/** Where each metric stops being good, and where it becomes poor (web.dev). */
export const THRESHOLDS: Record< string, [ number, number ] > = {
	score: [ 90, 50 ],
	ttfb: [ 800, 1800 ],
	fcp: [ 1800, 3000 ],
	lcp: [ 2500, 4000 ],
	tbt: [ 200, 600 ],
	cls: [ 0.1, 0.25 ],
};

/**
 * How a metric rates.
 *
 * @param key   Metric.
 * @param value Value.
 * @return Rating, or null for a metric without thresholds.
 */
export function rating( key: string, value: number | null ): Rating | null {
	const limits = THRESHOLDS[ key ];
	if ( ! limits || value === null ) {
		return null;
	}
	const [ good, poor ] = limits;
	if ( key === 'score' ) {
		if ( value >= good ) {
			return 'good';
		}
		return value >= poor ? 'average' : 'poor';
	}
	if ( value <= good ) {
		return 'good';
	}
	return value <= poor ? 'average' : 'poor';
}

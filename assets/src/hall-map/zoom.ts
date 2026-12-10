/**
 * Pan and zoom of the public hall map as pure view-box math (ADR-0020).
 */

export interface View {
	x: number;
	y: number;
	width: number;
	height: number;
}

/** How far in the map can be zoomed, relative to the whole hall. */
export const MAX_ZOOM = 8;

/** The zoom step of the buttons. */
export const STEP = 1.5;

/**
 * Keeps the view inside the hall and between the whole hall and MAX_ZOOM.
 *
 * @param view The view.
 * @param hall The whole hall.
 */
export function clamp( view: View, hall: View ): View {
	const width = Math.min(
		hall.width,
		Math.max( hall.width / MAX_ZOOM, view.width )
	);
	const height = ( width / hall.width ) * hall.height;

	return {
		x: Math.min( Math.max( view.x, hall.x ), hall.x + hall.width - width ),
		y: Math.min(
			Math.max( view.y, hall.y ),
			hall.y + hall.height - height
		),
		width,
		height,
	};
}

/**
 * Zooms by a factor (> 1 in, < 1 out) keeping the given hall point in place.
 *
 * @param view   The view.
 * @param hall   The whole hall.
 * @param factor The zoom factor.
 * @param px     The x of the fixed point in hall units.
 * @param py     The y of the fixed point in hall units.
 */
export function zoomAt(
	view: View,
	hall: View,
	factor: number,
	px: number,
	py: number
): View {
	const width = Math.min(
		hall.width,
		Math.max( hall.width / MAX_ZOOM, view.width / factor )
	);
	const scale = width / view.width;

	return clamp(
		{
			x: px - ( px - view.x ) * scale,
			y: py - ( py - view.y ) * scale,
			width,
			height: view.height * scale,
		},
		hall
	);
}

/**
 * Moves the view by a distance in hall units.
 *
 * @param view The view.
 * @param hall The whole hall.
 * @param dx   The x distance.
 * @param dy   The y distance.
 */
export function pan( view: View, hall: View, dx: number, dy: number ): View {
	return clamp( { ...view, x: view.x - dx, y: view.y - dy }, hall );
}

/**
 * Whether the view shows less than the whole hall.
 *
 * @param view The view.
 * @param hall The whole hall.
 */
export function isZoomed( view: View, hall: View ): boolean {
	return view.width < hall.width;
}

/**
 * Test fixture: the same valid document as tests/Unit/Hall/Hall_Layout_Test::document().
 */
import type { Layout } from './layout';

export function documentFixture(): Layout {
	return {
		schema: 1,
		width: 2000,
		height: 1500,
		grid: 50,
		objects: [
			{
				id: 't1',
				type: 'table',
				shape: 'round',
				number: '1',
				seats: 8,
				seat_labels: { 1: 'A' },
				x: 100,
				y: 100,
				width: 150,
				height: 150,
				rotation: 0,
			},
			{
				id: 't2',
				type: 'table',
				shape: 'rect',
				number: '2',
				seats: 6,
				disabled_seats: [ 6 ],
				x: 400,
				y: 100,
				width: 200,
				height: 100,
				rotation: 90,
			},
			{
				id: 's1',
				type: 'seat',
				row: 'A',
				label: '1',
				x: 800,
				y: 100,
				width: 40,
				height: 40,
				rotation: 0,
			},
			{
				id: 'l1',
				type: 'label',
				text: 'Podium',
				x: 100,
				y: 1000,
				width: 300,
				height: 50,
				rotation: 0,
			},
		],
	};
}

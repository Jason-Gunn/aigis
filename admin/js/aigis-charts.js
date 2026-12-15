/**
 * AI Governance and Infrastructure Suite — Chart.js Initialisation
 *
 * Reads window.aigisChartData (set by wp_add_inline_script) and renders
 * all charts declared within it using the active AIGIS / ReAtrium theme tokens.
 *
 * Depends on: Chart.js 4.x (registered as 'chart-js' by AIGIS_Admin)
 */

/* global aigisChartData, Chart */
( function () {
	'use strict';

	if ( typeof aigisChartData === 'undefined' || typeof Chart === 'undefined' ) {
		return;
	}

	// -----------------------------------------------------------------------
	// Read live theme tokens from .aigis-wrap (supports dark & light presets)
	// -----------------------------------------------------------------------
	const themeRoot = document.querySelector( '.aigis-wrap' ) || document.documentElement;
	const styles    = window.getComputedStyle( themeRoot );
	const token     = ( name, fallback ) => ( styles.getPropertyValue( name ) || '' ).trim() || fallback;

	const ACCENT    = token( '--ra-accent',    '#7d64fa' );
	const BLUE      = '#38bdf8';
	const GREEN     = '#34d399';
	const AMBER     = '#f59e0b';
	const RED       = '#f87171';
	const GRAY      = token( '--ra-muted',     '#94a3b8' );
	const TEXT      = token( '--ra-text',      '#0f172a' );
	const TEXT_SOFT = token( '--ra-text-soft', '#334155' );
	const SURFACE   = token( '--ra-surface',   '#ffffff' );
	const SURFACE_2 = token( '--ra-surface-2', '#f6f8fc' );
	const BORDER    = token( '--ra-border',    '#e2e7f1' );
	const GRID      = token( '--ra-border-soft', 'rgba(148, 163, 184, 0.16)' );

	const PALETTE = [
		ACCENT, BLUE, GREEN, AMBER, '#a855f7', RED,
		'#14b8a6', '#fb923c', '#60a5fa', '#facc15', '#22c55e', '#ec4899',
	];

	function compactNumber( val ) {
		const n = Number( val ) || 0;
		if ( n >= 1000000 ) {
			return ( n / 1000000 ).toFixed( 1 ) + 'M';
		}
		if ( n >= 1000 ) {
			return Math.round( n / 1000 ) + 'k';
		}
		return String( n );
	}

	// -----------------------------------------------------------------------
	// Default chart options (theme-aware)
	// -----------------------------------------------------------------------
	const defaultOptions = {
		responsive: true,
		maintainAspectRatio: false,
		plugins: {
			legend: {
				labels: {
					boxWidth: 12,
					color   : TEXT_SOFT,
					font    : { size: 12 },
				},
			},
			tooltip: {
				mode           : 'index',
				intersect      : false,
				backgroundColor: SURFACE_2,
				titleColor     : TEXT,
				bodyColor      : TEXT_SOFT,
				borderColor    : BORDER,
				borderWidth    : 1,
				padding        : 10,
			},
		},
	};

	const axisTicks = { color: GRAY, font: { size: 11 } };

	const lineScales = {
		x: {
			grid : { color: GRID },
			ticks: axisTicks,
		},
		y: {
			beginAtZero: true,
			grid       : { color: GRID },
			ticks      : axisTicks,
		},
	};

	// -----------------------------------------------------------------------
	// Usage trend (line chart with balanced dual axes for sessions & tokens)
	// -----------------------------------------------------------------------
	const $usage = document.getElementById( 'aigis-chart-usage-trend' );
	if ( $usage && aigisChartData.usageTrend ) {
		const d        = aigisChartData.usageTrend;
		const datasets = [
			{
				label          : 'Sessions',
				data           : d.sessions,
				borderColor    : BLUE,
				backgroundColor: 'rgba(56, 189, 248, 0.16)',
				tension        : 0.35,
				fill           : true,
				pointRadius    : 2.5,
				pointHoverRadius: 5,
				yAxisID        : 'y',
			},
		];

		const scales = {
			x: { grid: { color: GRID }, ticks: axisTicks },
			y: { beginAtZero: true, position: 'left', grid: { color: GRID }, ticks: axisTicks },
		};

		if ( d.tokens ) {
			datasets.push( {
				label           : 'Tokens',
				data            : d.tokens,
				borderColor     : GREEN,
				backgroundColor : 'rgba(52, 211, 153, 0.10)',
				tension         : 0.35,
				fill            : true,
				pointRadius     : 2.5,
				pointHoverRadius: 5,
				yAxisID         : 'y1',
			} );
			scales.y1 = {
				beginAtZero: true,
				position   : 'right',
				grid       : { drawOnChartArea: false },
				ticks      : {
					...axisTicks,
					callback: ( value ) => compactNumber( value ),
				},
			};
		}

		new Chart( $usage, {
			type: 'line',
			data: { labels: d.labels, datasets },
			options: { ...defaultOptions, scales },
		} );
	}

	// -----------------------------------------------------------------------
	// Model breakdown (doughnut with percentage labels)
	// -----------------------------------------------------------------------
	const $models = document.getElementById( 'aigis-chart-model-breakdown' );
	if ( $models && aigisChartData.modelBreakdown ) {
		const d      = aigisChartData.modelBreakdown;
		const tokens = ( d.tokens || [] ).map( ( v ) => Number( v ) || 0 );
		const total  = tokens.reduce( ( sum, v ) => sum + v, 0 );
		const labels = ( d.labels || [] ).map( ( lbl, i ) => {
			if ( total <= 0 ) {
				return lbl;
			}
			const pct = Math.round( ( tokens[ i ] / total ) * 100 );
			return `${lbl} (${pct}%)`;
		} );

		new Chart( $models, {
			type: 'doughnut',
			data: {
				labels,
				datasets: [ {
					data           : tokens,
					backgroundColor: PALETTE.slice( 0, labels.length ),
					borderColor    : SURFACE,
					borderWidth    : 2,
				} ],
			},
			options: {
				...defaultOptions,
				cutout: '62%',
				plugins: {
					...defaultOptions.plugins,
					legend: {
						position: 'right',
						labels  : {
							boxWidth: 12,
							usePointStyle: true,
							pointStyle: 'circle',
							color   : TEXT_SOFT,
							font    : { size: 12 },
						},
					},
				},
			},
		} );
	}

	// -----------------------------------------------------------------------
	// Department cost (horizontal bar)
	// -----------------------------------------------------------------------
	const $deptCost = document.getElementById( 'aigis-chart-dept-cost' );
	if ( $deptCost && aigisChartData.deptCost ) {
		const d = aigisChartData.deptCost;
		new Chart( $deptCost, {
			type: 'bar',
			data: {
				labels  : d.labels,
				datasets: [ {
					label          : 'Cost (USD)',
					data           : d.costs,
					backgroundColor: ACCENT,
					borderRadius   : 4,
				} ],
			},
			options: {
				...defaultOptions,
				indexAxis: 'y',
				scales: {
					x: { beginAtZero: true, grid: { color: GRID }, ticks: axisTicks },
					y: { grid: { display: false }, ticks: axisTicks },
				},
			},
		} );
	}

	// -----------------------------------------------------------------------
	// Eval pass-rate trend (line)
	// -----------------------------------------------------------------------
	const $evalTrend = document.getElementById( 'aigis-chart-eval-trend' );
	if ( $evalTrend && aigisChartData.evalTrend ) {
		const d = aigisChartData.evalTrend;
		new Chart( $evalTrend, {
			type: 'line',
			data: {
				labels  : d.labels,
				datasets: [
					{
						label       : 'Pass rate %',
						data        : d.pass_rate,
						borderColor : GREEN,
						backgroundColor: 'rgba(52, 211, 153, 0.14)',
						tension     : 0.3,
						fill        : true,
						pointRadius : 3,
					},
					{
						label       : 'Fail rate %',
						data        : d.fail_rate,
						borderColor : RED,
						tension     : 0.3,
						fill        : false,
						pointRadius : 3,
					},
				],
			},
			options: {
				...defaultOptions,
				scales: {
					...lineScales,
					y: { min: 0, max: 100, grid: { color: GRID }, ticks: axisTicks },
				},
			},
		} );
	}

	// -----------------------------------------------------------------------
	// Cost trend (line with optional budget overlay)
	// -----------------------------------------------------------------------
	const $costTrend = document.getElementById( 'aigis-chart-cost-trend' );
	if ( $costTrend && aigisChartData.costTrend ) {
		const d        = aigisChartData.costTrend;
		const datasets = [
			{
				label          : 'Actual Spend ($)',
				data           : d.actual,
				borderColor    : BLUE,
				backgroundColor: 'rgba(56, 189, 248, 0.16)',
				tension        : 0.3,
				fill           : true,
				pointRadius    : 2.5,
			},
		];
		if ( d.budget ) {
			datasets.push( {
				label       : 'Budget ($)',
				data        : d.budget,
				borderColor : AMBER,
				borderDash  : [ 6, 3 ],
				tension     : 0,
				fill        : false,
				pointRadius : 0,
			} );
		}
		new Chart( $costTrend, {
			type: 'line',
			data: { labels: d.labels, datasets },
			options: { ...defaultOptions, scales: lineScales },
		} );
	}

	// -----------------------------------------------------------------------
	// Budget utilisation (stacked bar)
	// -----------------------------------------------------------------------
	const $budgetBar = document.getElementById( 'aigis-chart-budget-utilisation' );
	if ( $budgetBar && aigisChartData.budgetUtil ) {
		const d = aigisChartData.budgetUtil;
		new Chart( $budgetBar, {
			type: 'bar',
			data: {
				labels  : d.labels,
				datasets: [
					{
						label          : 'Used ($)',
						data           : d.used,
						backgroundColor: d.used.map( ( v, i ) =>
							d.pct[ i ] >= 100 ? RED :
							d.pct[ i ] >= 80  ? AMBER : ACCENT ),
						borderRadius: 4,
					},
					{
						label          : 'Remaining ($)',
						data           : d.remaining,
						backgroundColor: 'rgba(148, 163, 184, 0.25)',
						borderRadius   : 4,
					},
				],
			},
			options: {
				...defaultOptions,
				scales: {
					x: { stacked: true, grid: { display: false }, ticks: axisTicks },
					y: { stacked: true, beginAtZero: true, grid: { color: GRID }, ticks: axisTicks },
				},
			},
		} );
	}

} )();

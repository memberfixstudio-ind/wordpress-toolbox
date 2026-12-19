/**
 * Editor side of the On This Page block. Written without a build step.
 *
 * The block saves nothing but its settings. The editor shows a live preview
 * built from the heading blocks in the post, and the PHP render callback
 * builds the real list from the rendered page.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var _n = wp.i18n._n;
	var be = wp.blockEditor;
	var c = wp.components;
	var useSelect = wp.data.useSelect;
	var decode = wp.htmlEntities.decodeEntities;

	var LEVELS = [ 2, 3, 4, 5, 6 ].map( function ( level ) {
		return { value: String( level ), label: 'H' + level };
	} );

	/**
	 * Plain text of a heading's content, which is a string or RichTextData.
	 */
	function plainText( content ) {
		var html = content && content.toHTMLString ? content.toHTMLString() : String( content || '' );
		return decode( html.replace( /<[^>]*>/g, '' ) ).replace( /\s+/g, ' ' ).trim();
	}

	/**
	 * Heading blocks in document order, including those inside groups and columns.
	 */
	function collectHeadings( blocks, out ) {
		blocks.forEach( function ( block ) {
			if ( 'core/heading' === block.name ) {
				var className = ' ' + ( block.attributes.className || '' ) + ' ';
				var text = plainText( block.attributes.content );
				if ( text && -1 === className.indexOf( ' no-toc ' ) ) {
					out.push( { level: block.attributes.level || 2, text: text, clientId: block.clientId } );
				}
			}
			if ( block.innerBlocks && block.innerBlocks.length ) {
				collectHeadings( block.innerBlocks, out );
			}
		} );
		return out;
	}

	/**
	 * Turn the flat list into a tree with the same nesting rules as the PHP side.
	 */
	function toTree( headings ) {
		var root = { level: 0, children: [] };
		var stack = [ root ];

		headings.forEach( function ( heading ) {
			var node = { heading: heading, level: heading.level, children: [] };
			while ( stack.length > 1 && heading.level <= stack[ stack.length - 1 ].level ) {
				stack.pop();
			}
			stack[ stack.length - 1 ].children.push( node );
			stack.push( node );
		} );

		return root.children;
	}

	function List( props ) {
		return el(
			props.numbered ? 'ol' : 'ul',
			{ className: props.top ? 'on-this-page__list' : undefined },
			props.nodes.map( function ( node ) {
				return el(
					'li',
					{ key: node.heading.clientId },
					el( 'span', { className: 'on-this-page__link' }, node.heading.text ),
					node.children.length ? el( List, { nodes: node.children, numbered: props.numbered } ) : null
				);
			} )
		);
	}

	function Edit( props ) {
		var a = props.attributes;
		var set = props.setAttributes;
		var min = Math.min( a.minLevel, a.maxLevel );
		var max = Math.max( a.minLevel, a.maxLevel );
		var title = a.title || __( 'On this page', 'on-this-page' );

		var headings = useSelect( function ( select ) {
			return collectHeadings( select( 'core/block-editor' ).getBlocks(), [] );
		}, [] );

		var inRange = headings.filter( function ( h ) {
			return h.level >= min && h.level <= max;
		} );

		var blockProps = be.useBlockProps( {
			'aria-label': title,
			className: a.collapsible ? 'is-collapsible' : undefined,
		} );

		var heading =
			a.collapsible || a.showTitle
				? el( 'p', { className: 'on-this-page__title' }, a.collapsible ? '▾ ' + title : title )
				: null;

		var body = inRange.length
			? el( List, { nodes: toTree( inRange ), numbered: a.numbered, top: true } )
			: el(
					'p',
					{ className: 'on-this-page__empty' },
					sprintf(
						/* translators: 1: lowest heading level, e.g. H2. 2: highest heading level, e.g. H3. */
						__( 'Add %1$s–%2$s headings to this post and they will be listed here. On the live page, this box is left out until there is something to list.', 'on-this-page' ),
						'H' + min,
						'H' + max
					)
			  );

		var levelHelp = sprintf(
			/* translators: %d: number of headings. */
			_n( '%d heading on this page will be listed.', '%d headings on this page will be listed.', inRange.length, 'on-this-page' ),
			inRange.length
		);

		return el(
			wp.element.Fragment,
			null,
			el(
				be.InspectorControls,
				null,
				el(
					c.PanelBody,
					{ title: __( 'Contents', 'on-this-page' ) },
					el( c.TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Title', 'on-this-page' ),
						value: a.title,
						placeholder: __( 'On this page', 'on-this-page' ),
						help: __( 'Also used as the name screen readers announce for this navigation.', 'on-this-page' ),
						onChange: function ( value ) {
							set( { title: value } );
						},
					} ),
					el( c.ToggleControl, {
						__nextHasNoMarginBottom: true,
						label: __( 'Show the title', 'on-this-page' ),
						checked: a.showTitle || a.collapsible,
						disabled: a.collapsible,
						help: a.collapsible ? __( 'A collapsible list always shows its title, because that is what readers click.', 'on-this-page' ) : undefined,
						onChange: function ( value ) {
							set( { showTitle: value } );
						},
					} ),
					el(
						'div',
						{ className: 'on-this-page-levels' },
						el( c.SelectControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: __( 'From', 'on-this-page' ),
							value: String( a.minLevel ),
							options: LEVELS,
							onChange: function ( value ) {
								set( { minLevel: parseInt( value, 10 ) } );
							},
						} ),
						el( c.SelectControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: __( 'To', 'on-this-page' ),
							value: String( a.maxLevel ),
							options: LEVELS,
							onChange: function ( value ) {
								set( { maxLevel: parseInt( value, 10 ) } );
							},
						} )
					),
					el( 'p', { className: 'on-this-page-count' }, levelHelp ),
					el( c.ToggleControl, {
						__nextHasNoMarginBottom: true,
						label: __( 'Numbered list', 'on-this-page' ),
						checked: a.numbered,
						onChange: function ( value ) {
							set( { numbered: value } );
						},
					} ),
					el( c.ToggleControl, {
						__nextHasNoMarginBottom: true,
						label: __( 'Let readers collapse it', 'on-this-page' ),
						checked: a.collapsible,
						onChange: function ( value ) {
							set( { collapsible: value } );
						},
					} ),
					a.collapsible
						? el( c.ToggleControl, {
								__nextHasNoMarginBottom: true,
								label: __( 'Start collapsed', 'on-this-page' ),
								checked: a.startCollapsed,
								onChange: function ( value ) {
									set( { startCollapsed: value } );
								},
						  } )
						: null,
					el(
						'p',
						{ className: 'on-this-page-tip' },
						__( 'To leave a heading out, select it and add no-toc under Advanced → Additional CSS class(es).', 'on-this-page' )
					)
				)
			),
			el( 'nav', blockProps, heading, body )
		);
	}

	wp.blocks.registerBlockType( 'on-this-page/toc', {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );

/* Fyntix blocks editor: server-side preview + inspector fields for every editable text/image. */
( function ( wp ) {
	const { registerBlockType, getBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps, MediaUpload, MediaUploadCheck, InnerBlocks } = wp.blockEditor;
	const { PanelBody, TextControl, TextareaControl, Button, Notice } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const data = window.fyntixBlocks || { blocks: {} };

	function sectionEdit( name ) {
		const fields = data.blocks[ name ];
		return function Edit( { attributes, setAttributes } ) {
			const props = useBlockProps( { className: 'fyntix-editor-preview' } );
			const texts = Object.entries( fields.texts || {} ).map( ( [ key, def ] ) =>
				el( def.length > 60 ? TextareaControl : TextControl, {
					key, label: def.length > 48 ? def.slice( 0, 48 ) + '…' : def, value: attributes[ key ] ?? def,
					onChange: ( v ) => setAttributes( { [ key ]: v } ), __nextHasNoMarginBottom: true,
				} ) );
			const images = Object.entries( fields.images || {} ).map( ( [ key, def ] ) =>
				el( 'div', { key, style: { marginBottom: '16px' } },
					el( TextControl, { label: def.split( '/' ).pop(), value: attributes[ key ] ?? def, onChange: ( v ) => setAttributes( { [ key ]: v } ), __nextHasNoMarginBottom: true } ),
					el( MediaUploadCheck, null, el( MediaUpload, {
						allowedTypes: [ 'image' ], onSelect: ( m ) => setAttributes( { [ key ]: m.url } ),
						render: ( { open } ) => el( Button, { variant: 'secondary', onClick: open }, 'Replace image' ),
					} ) ) ) );
			return el( Fragment, null,
				el( InspectorControls, null,
					el( PanelBody, { title: 'Text', initialOpen: true }, texts ),
					images.length ? el( PanelBody, { title: 'Images', initialOpen: false }, images ) : null ),
				el( 'div', props, el( ServerSideRender, { block: name, attributes } ) ) );
		};
	}

	Object.keys( data.blocks ).forEach( ( name ) => {
		if ( ! getBlockType( name ) ) registerBlockType( name, { edit: sectionEdit( name ), save: () => null } );
	} );
	const simple = ( name, label ) => {
		if ( ! getBlockType( name ) ) registerBlockType( name, { edit: () => el( 'div', useBlockProps(), el( Notice, { status: 'info', isDismissible: false }, label ) ), save: () => null } );
	};
	simple( 'fyntix/page-content', 'Page sections (renders this page’s Fyntix blocks)' );
	simple( 'fyntix/blog-index', 'Blog index (original Fyntix blog cards, latest posts)' );
	simple( 'fyntix/blog-article', 'Blog article (original Fyntix article layout)' );
	if ( ! getBlockType( 'fyntix/app' ) ) {
		registerBlockType( 'fyntix/app', {
			edit: () => el( 'div', useBlockProps(), el( InnerBlocks ) ),
			save: () => el( InnerBlocks.Content ),
		} );
	}
} )( window.wp );

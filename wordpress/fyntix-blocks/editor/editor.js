/* Fyntix blocks editor: server-side preview + sidebar fields for every editable text, image and link. */
( function ( wp ) {
	const { registerBlockType, getBlockType } = wp.blocks;
	const { createElement: el, Fragment, useState, useEffect } = wp.element;
	const { InspectorControls, useBlockProps, MediaUpload, MediaUploadCheck, InnerBlocks } = wp.blockEditor;
	const { PanelBody, TextControl, TextareaControl, Button, Notice, ComboboxControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const data = window.fyntixBlocks || { blocks: {} };
	const short = ( s, n ) => ( s.length > n ? s.slice( 0, n ) + '…' : s );

	/** Sidebar panels for a fields map. get(group, key, def) / set(group, key, value). */
	function panels( fields, get, set, title ) {
		const texts = Object.entries( fields.texts || {} ).map( ( [ key, def ] ) =>
			el( def.length > 60 ? TextareaControl : TextControl, {
				key, label: short( def, 48 ), value: get( 'texts', key, def ),
				onChange: ( v ) => set( 'texts', key, v ), __nextHasNoMarginBottom: true,
			} ) );
		const images = Object.entries( fields.images || {} ).map( ( [ key, def ] ) =>
			el( 'div', { key, style: { marginBottom: '16px' } },
				el( TextControl, { label: def.split( '/' ).pop(), value: get( 'images', key, def ), onChange: ( v ) => set( 'images', key, v ), __nextHasNoMarginBottom: true } ),
				el( MediaUploadCheck, null, el( MediaUpload, {
					allowedTypes: [ 'image' ], onSelect: ( m ) => set( 'images', key, m.url ),
					render: ( { open } ) => el( Button, { variant: 'secondary', onClick: open }, 'Replace image' ),
				} ) ) ) );
		const links = Object.entries( fields.links || {} ).map( ( [ key, def ] ) =>
			el( TextControl, { key, label: 'Link: ' + short( def, 40 ), type: 'url', value: get( 'links', key, def ), onChange: ( v ) => set( 'links', key, v ), __nextHasNoMarginBottom: true } ) );
		return [
			el( PanelBody, { key: 't', title: title || 'Text', initialOpen: true }, texts.length ? texts : 'No editable text.' ),
			images.length ? el( PanelBody, { key: 'i', title: 'Images (' + images.length + ')', initialOpen: false }, images ) : null,
			links.length ? el( PanelBody, { key: 'l', title: 'Links (' + links.length + ')', initialOpen: false }, links ) : null,
		];
	}

	// Home page sections: one attribute per field.
	function sectionEdit( name ) {
		const fields = data.blocks[ name ];
		return function Edit( { attributes, setAttributes } ) {
			const props = useBlockProps( { className: 'fyntix-editor-preview' } );
			return el( Fragment, null,
				el( InspectorControls, null, panels( fields, ( g, k, d ) => attributes[ k ] ?? d, ( g, k, v ) => setAttributes( { [ k ]: v } ) ) ),
				el( 'div', props, el( ServerSideRender, { block: name, attributes } ) ) );
		};
	}
	Object.keys( data.blocks ).forEach( ( name ) => {
		if ( ! getBlockType( name ) ) registerBlockType( name, { edit: sectionEdit( name ), save: () => null } );
	} );

	// Generic original section (all other pages): pick any original section, then edit it.
	let sectionList = null;
	function RefEdit( { attributes, setAttributes } ) {
		const props = useBlockProps( { className: 'fyntix-editor-preview' } );
		const [ info, setInfo ] = useState( null );
		const [ options, setOptions ] = useState( sectionList || [] );
		useEffect( () => {
			if ( sectionList ) return;
			wp.apiFetch( { path: '/fyntix/v1/sections' } ).then( ( list ) => { sectionList = list.map( ( s ) => ( { value: s.ref, label: s.label } ) ); setOptions( sectionList ); } ).catch( () => {} );
		}, [] );
		useEffect( () => {
			setInfo( null );
			if ( ! attributes.ref ) return;
			wp.apiFetch( { path: '/fyntix/v1/section?ref=' + encodeURIComponent( attributes.ref ) } ).then( setInfo ).catch( () => setInfo( { label: 'Unknown section', fields: {} } ) );
		}, [ attributes.ref ] );
		const groups = { texts: attributes.texts || {}, images: attributes.images || {}, links: attributes.links || {} };
		const picker = el( PanelBody, { title: 'Section', initialOpen: ! attributes.ref },
			el( ComboboxControl, { label: 'Original section to show', value: attributes.ref, options, onChange: ( ref ) => setAttributes( { ref: ref || '', texts: {}, images: {}, links: {} } ), __nextHasNoMarginBottom: true } ) );
		return el( Fragment, null,
			el( InspectorControls, null, picker,
				info ? panels( info.fields || {}, ( g, k, d ) => groups[ g ][ k ] ?? d, ( g, k, v ) => setAttributes( { [ g ]: { ...groups[ g ], [ k ]: v } } ), 'Text · ' + short( info.label, 40 ) ) : null ),
			el( 'div', props, attributes.ref
				? el( ServerSideRender, { block: 'fyntix/section', attributes } )
				: el( Notice, { status: 'info', isDismissible: false }, 'Choose an original Fyntix section in the sidebar (Section → Original section to show).' ) ) );
	}
	if ( ! getBlockType( 'fyntix/section' ) ) registerBlockType( 'fyntix/section', { edit: RefEdit, save: () => null } );

	// "Fyntix SEO" document panel: page title + meta description (src/seo.ts values).
	const PanelComp = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( PanelComp && wp.plugins && wp.data ) {
		wp.plugins.registerPlugin( 'fyntix-seo', { render: function SeoPanel() {
			const meta = wp.data.useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {}, [] );
			const { editPost } = wp.data.useDispatch( 'core/editor' );
			if ( ! ( '_fyntix_seo_title' in meta ) ) return null;
			return el( PanelComp, { name: 'fyntix-seo', title: 'Fyntix SEO' },
				el( TextControl, { label: 'SEO title', help: 'Empty: "<title> | Fyntix"', value: meta._fyntix_seo_title || '', onChange: ( v ) => editPost( { meta: { _fyntix_seo_title: v } } ), __nextHasNoMarginBottom: true } ),
				el( TextareaControl, { label: 'Meta description', help: 'Empty: the excerpt', value: meta._fyntix_seo_description || '', onChange: ( v ) => editPost( { meta: { _fyntix_seo_description: v } } ), __nextHasNoMarginBottom: true } ) );
		} } );
	}

	const simple = ( name, label ) => {
		if ( ! getBlockType( name ) ) registerBlockType( name, { edit: () => el( 'div', useBlockProps(), el( Notice, { status: 'info', isDismissible: false }, label ) ), save: () => null } );
	};
	simple( 'fyntix/page-content', 'Page sections (renders this page’s Fyntix blocks)' );
	if ( ! getBlockType( 'fyntix/blog-index' ) ) registerBlockType( 'fyntix/blog-index', { edit: ( { attributes } ) => el( 'div', useBlockProps( { className: 'fyntix-editor-preview' } ), el( ServerSideRender, { block: 'fyntix/blog-index', attributes } ) ), save: () => null } );
	simple( 'fyntix/blog-article', 'Blog article (original Fyntix article layout)' );
	if ( ! getBlockType( 'fyntix/app' ) ) {
		registerBlockType( 'fyntix/app', {
			edit: () => el( 'div', useBlockProps(), el( InnerBlocks ) ),
			save: () => el( InnerBlocks.Content ),
		} );
	}
} )( window.wp );

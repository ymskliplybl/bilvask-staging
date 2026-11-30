(function(blocks,element,editor){
    const el=element.createElement;
    blocks.registerBlockType('bilvask/fleet-pricing',{
        apiVersion:3,title:'Bilvask — Flotaprísir',icon:'calculator',category:'widgets',
        description:'Edit the native table below. The frontend calculator reads these same bands and prices. Columns: fleet size, 3 years, 5 years.',
        supports:{html:false},
        edit:function(){return el('div',editor.useBlockProps({className:'bv-fleet-editor'}),
            el('p',{},'Flotaprísir: broyt talvu her. Roknarin brúkar somu prísir. Raðir: 1–30, 31–60, 61–100, 101+.'),
            el(editor.InnerBlocks,{allowedBlocks:['core/table'],template:[['core/table']],templateLock:'all'}));},
        save:function(){return el(editor.InnerBlocks.Content);}
    });
})(wp.blocks,wp.element,wp.blockEditor);

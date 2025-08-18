wp.domReady(function () {
  const allowedEmbedBlocks = [
    'youtube',
    'vimeo',
    'tiktok',
    'twitter',
    'instagram',
    'facebook',
    
    
    
  ];
  wp.blocks.getBlockVariations('core/embed').forEach(function (blockVariation) {
    if (-1 === allowedEmbedBlocks.indexOf(blockVariation.name)) {
      wp.blocks.unregisterBlockVariation('core/embed', blockVariation.name);
    }
  });
});
// Builder live preview: title/description/theme + field labels update as you type.
(function(){
  var title=document.getElementById('set-title'),desc=document.getElementById('set-desc'),
      theme=document.getElementById('set-theme');
  if(title)title.addEventListener('input',function(){
    var pv=document.getElementById('pv-title'); if(pv)pv.textContent=title.value;});
  if(desc)desc.addEventListener('input',function(){
    var pv=document.getElementById('pv-desc'); if(pv)pv.textContent=desc.value;});
  if(theme)theme.addEventListener('input',function(){
    document.body.style.setProperty('--brand',theme.value);});
  // Reflect label edits in the preview list (best-effort, order-matched).
  var cards=document.querySelectorAll('[data-field-card]');
  var pvFields=document.getElementById('pv-fields');
  if(cards.length&&pvFields){
    cards.forEach(function(card,i){
      var label=card.querySelector('[data-f="label"]');
      if(!label)return;
      label.addEventListener('input',function(){
        var blocks=pvFields.children;
        if(blocks[i]){var t=blocks[i].querySelector('label,legend,h3')||blocks[i];
          if(t.firstChild&&t.firstChild.nodeType===3)t.firstChild.textContent=label.value;
          else if(t.tagName==='H3')t.textContent=label.value;}
      });
    });
  }
})();

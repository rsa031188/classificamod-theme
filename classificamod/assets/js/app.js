document.addEventListener('DOMContentLoaded',function(){
  var toggle=document.querySelector('.menu-toggle'),nav=document.querySelector('.primary-navigation');
  if(toggle&&nav){toggle.addEventListener('click',function(){var open=nav.classList.toggle('is-open');toggle.setAttribute('aria-expanded',open?'true':'false');});}
  document.querySelectorAll('.cm-gallery__thumbs a').forEach(function(link){link.addEventListener('click',function(e){e.preventDefault();var main=document.querySelector('.cm-gallery__main img');if(main){main.src=link.href;}});});
  document.querySelectorAll('.sort-select').forEach(function(select){select.addEventListener('change',function(){var url=new URL(window.location.href);url.searchParams.set('sort',select.value);window.location.href=url.toString();});});
});

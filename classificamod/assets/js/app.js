document.addEventListener('DOMContentLoaded',function(){
  var toggle=document.querySelector('.menu-toggle'),nav=document.querySelector('.primary-navigation');
  if(toggle&&nav){toggle.addEventListener('click',function(){var open=nav.classList.toggle('is-open');toggle.setAttribute('aria-expanded',open?'true':'false');});}
  document.querySelectorAll('.cm-gallery__thumbs a').forEach(function(link){link.addEventListener('click',function(e){e.preventDefault();var main=document.querySelector('.cm-gallery__main img');if(main){main.src=link.href;}});});
  document.querySelectorAll('.sort-select').forEach(function(select){select.addEventListener('change',function(){var url=new URL(window.location.href);url.searchParams.set('sort',select.value);window.location.href=url.toString();});});
  document.querySelectorAll('[data-cm-register]').forEach(function(form){
    form.addEventListener('submit',function(event){
      var password=form.querySelector('[name="user_pass"]');
      var first=form.querySelector('[name="first_name"]');
      var last=form.querySelector('[name="last_name"]');
      var phone=form.querySelector('[name="phone"]');
      var invalid=[];
      if(!first||!first.value.trim()){invalid.push('Informe o nome.');}
      if(!last||!last.value.trim()){invalid.push('Informe o sobrenome.');}
      if(!phone||!phone.value.trim()){invalid.push('Informe o telefone.');}
      if(!password||password.value.length<8||!/^[\s\S]*[A-Z][\s\S]*$/.test(password.value)||!/^[\s\S]*[a-z][\s\S]*$/.test(password.value)||!/^[\s\S]*[0-9][\s\S]*$/.test(password.value)){invalid.push('Use uma senha com pelo menos 8 caracteres, letras maiúsculas, minúsculas e números.');}
      if(invalid.length){event.preventDefault();window.alert(invalid.join('\n'));password&&password.focus();}
    });
  });
});

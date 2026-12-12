/**
 * Script de arranque de la capa de movimiento (lo inserta `MotionBoot` en el <head>, antes del primer pintado). Pone
 * `js-motion` en <html> solo si hay IntersectionObserver y no se pide movimiento reducido; marca `cc-intro-seen` desde la
 * segunda página de la sesión (la intro del héroe corre una vez). Si la capa de movimiento no arranca en 4 s, quita la
 * clase: el contenido nunca queda oculto.
 *
 * Anota en `window.__ccMotionBoot` las clases que dejó puestas, para que `MotionBoot` pueda reponerlas si React las borra
 * (remontaje de Strict Mode en desarrollo).
 */
export const MOTION_BOOT_SCRIPT = `(function(){try{var d=document.documentElement,c=[];window.__ccMotionBoot=c;if(!('IntersectionObserver' in window)||window.matchMedia('(prefers-reduced-motion: reduce)').matches)return;d.classList.add('js-motion');c.push('js-motion');try{if(sessionStorage.getItem('cc-intro')){d.classList.add('cc-intro-seen');c.push('cc-intro-seen')}else sessionStorage.setItem('cc-intro','1')}catch(e){}setTimeout(function(){if(!window.__ccMotionReady){d.classList.remove('js-motion');var i=c.indexOf('js-motion');if(i>-1)c.splice(i,1)}},4000)}catch(e){}})();`;

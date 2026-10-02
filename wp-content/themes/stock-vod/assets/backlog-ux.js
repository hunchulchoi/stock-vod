document.addEventListener('DOMContentLoaded',()=>{
 if(document.querySelector('.tutor-learning-page'))document.body.classList.add('sv-learning-screen');
 document.querySelectorAll('.sv-card-grid--carousel').forEach((grid,i)=>{
  if(grid.children.length<2)return;
  const hint=document.createElement('p');hint.className='sv-carousel-hint';hint.id='sv-carousel-hint-'+i;hint.textContent='옆으로 넘겨 다른 강의도 살펴보세요 →';grid.before(hint);grid.setAttribute('aria-describedby',hint.id);
 });
});

/** One source of truth: the core/table nested inside each fleet-pricing block. */
document.querySelectorAll('[data-bilvask-fleet]').forEach(root=>{
    const rows=[...root.querySelectorAll('tbody tr')];
    const bands=rows.map(row=>{
        const cells=[...row.cells].map(c=>c.textContent.trim());
        const band=cells[0]?.match(/^(\d+)\s*(?:[–—-]\s*(\d+)|(\+))/);
        const number=value=>/^\d+(?:[.,]\d+)?\s*(?:DKK|kr\.?)?$/i.test(value)?Number(value.replace(/\s*(?:DKK|kr\.?)$/i,'').replace(',','.')):NaN;
        return {min:band?Number(band[1]):NaN,max:band?(band[3]?Infinity:Number(band[2])):NaN,rates:{3:number(cells[1]||''),5:number(cells[2]||'')}};
    });
    const valid=bands.length>0&&bands.every((b,i)=>b.min===(i?bands[i-1].max+1:1)&&b.max>=b.min&&Object.values(b.rates).every(n=>Number.isFinite(n)&&n>0))&&bands.at(-1).max===Infinity;
    const size=root.querySelector('[data-fleet-size]'),range=root.querySelector('[data-fleet-range]'),output=root.querySelector('[data-fleet-price]'),label=root.querySelector('[data-fleet-label]');
    function update(){
        const n=Number(size.value),term=root.querySelector('input[type=radio]:checked')?.value;
        const index=valid&&Number.isInteger(n)&&n>=1&&n<=100000?bands.findIndex(b=>n>=b.min&&n<=b.max):-1;
        output.textContent=index<0?'—':bands[index].rates[term]+' DKK';
        label.textContent=!valid?'Prístalvan skal kannast.':index<0?'Vel eitt heilt tal frá 1 til 100.000':'fyri hvørt vask';
        rows.forEach((r,i)=>r.classList.toggle('active',i===index));
    }
    range.addEventListener('input',()=>{size.value=range.value;update();});
    size.addEventListener('input',()=>{range.value=Math.min(200,Math.max(1,Number(size.value)||1));update();});
    root.querySelectorAll('input[type=radio]').forEach(r=>r.addEventListener('change',update));
    update();
});

const form=document.querySelector("#plate-form");
const input=document.querySelector("#plate");
const status=document.querySelector("#plate-status");
const panel=document.querySelector("#search-panel");
const close=document.querySelector("#close-panel");
const tab=document.querySelector(".tab");
const result=document.querySelector("#result");
const searchButton=form.querySelector("button[type=submit]");
const fields={
  plate:document.querySelector("#result-plate"),
  make:document.querySelector("#result-make"),
  model:document.querySelector("#result-model"),
  year:document.querySelector("#result-year"),
  version:document.querySelector("#result-version"),
  color:document.querySelector("#result-color"),
  fuel:document.querySelector("#result-fuel"),
};
const platePattern=/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/;

input.addEventListener("input",()=>{
  input.value=input.value.toUpperCase().replace(/[^A-Z0-9]/g,"").slice(0,7);
  status.textContent="A consulta mostra informações básicas do carro, sem dados do proprietário.";
  status.className="status";
  result.hidden=true;
});

form.addEventListener("submit",async event=>{
  event.preventDefault();
  const plate=input.value.trim().toUpperCase();
  if(!platePattern.test(plate)){
    status.textContent="Digite uma placa válida, como ABC1D23.";
    status.className="status error";
    input.focus();
    return;
  }

  searchButton.disabled=true;
  searchButton.textContent="Consultando…";
  status.textContent="Consultando os dados do carro…";
  status.className="status";
  result.hidden=true;

  try{
    const response=await fetch("/api/busca-placa?placa="+encodeURIComponent(plate),{
      method:"GET",
      headers:{Accept:"application/json"},
      cache:"no-store",
    });
    const data=await response.json().catch(()=>({}));
    if(!response.ok){
      status.textContent=data.error||"Não foi possível consultar essa placa.";
      status.className="status error";
      return;
    }

    fields.plate.textContent=data.placa||plate;
    fields.make.textContent=data.marca||"Não informada";
    fields.model.textContent=data.modelo||"Não informado";
    fields.year.textContent=[data.ano_fabricacao,data.ano_modelo].filter(Boolean).join(" / ")||"Não informado";
    fields.version.textContent=data.versao||"Não informada";
    fields.color.textContent=data.cor||"Não informada";
    fields.fuel.textContent=data.combustivel||"Não informado";
    result.hidden=false;
    status.textContent="Carro encontrado. Confira os dados antes de falar com a oficina.";
    status.className="status success";
  }catch{
    status.textContent="Não foi possível conectar à busca. Tente novamente.";
    status.className="status error";
  }finally{
    searchButton.disabled=false;
    searchButton.textContent="Buscar";
  }
});

close.addEventListener("click",()=>{
  panel.hidden=true;
  tab.setAttribute("aria-expanded","false");
});
tab.addEventListener("click",()=>{
  panel.hidden=!panel.hidden;
  tab.setAttribute("aria-expanded",String(!panel.hidden));
});

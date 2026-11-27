const json = (body, status = 200) =>
  new Response(JSON.stringify(body), {
    status,
    headers: {
      "Content-Type": "application/json; charset=utf-8",
      "Cache-Control": "no-store",
    },
  });

const platePattern = /^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/;

export default async function handler(request) {
  if (request.method !== "GET") {
    return json({ error: "Método não permitido." }, 405);
  }

  const requestUrl = new URL(request.url);
  const plate = (requestUrl.searchParams.get("placa") || "")
    .toUpperCase()
    .replace(/[^A-Z0-9]/g, "");

  if (!platePattern.test(plate)) {
    return json({ error: "Digite uma placa válida de carro." }, 400);
  }

  const apiKey = process.env.PLACAEFIPE_API_KEY;
  if (!apiKey) {
    return json({
      error: "A chave de teste ainda não foi configurada no Vercel.",
      code: "API_KEY_MISSING",
    }, 503);
  }

  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), 12000);

  try {
    const upstreamUrl = new URL(
      `https://api.placaefipe.com.br/v1/placas/${encodeURIComponent(plate)}`
    );
    upstreamUrl.searchParams.set("tipo", "basica");

    const response = await fetch(upstreamUrl, {
      method: "GET",
      headers: {
        Authorization: `Bearer ${apiKey}`,
        Accept: "application/json",
      },
      cache: "no-store",
      signal: controller.signal,
    });

    if (response.status === 404) {
      return json({ error: "Não encontramos um carro com essa placa." }, 404);
    }
    if (response.status === 401 || response.status === 403) {
      return json({
        error: "A chave de consulta não foi aceita. Confira a configuração no Vercel.",
        code: "API_KEY_INVALID",
      }, 502);
    }
    if (response.status === 429) {
      return json({
        error: "O limite de consultas foi atingido. Tente novamente mais tarde.",
      }, 429);
    }
    if (!response.ok) {
      return json({
        error: "O serviço de consulta está indisponível no momento.",
      }, 502);
    }

    const vehicle = await response.json();
    if (!vehicle?.marca || !vehicle?.modelo) {
      return json({ error: "Não encontramos um carro com essa placa." }, 404);
    }

    const typeInfo = [
      vehicle?.tecnico?.tipo,
      vehicle?.tecnico?.especie,
      vehicle?.tecnico?.segmento,
    ].filter(Boolean).join(" ").normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();

    if (typeInfo && /moto|motocic|caminh|onibus|reboque|trator/.test(typeInfo)) {
      return json({
        error: "A Busca Placa está configurada somente para carros.",
      }, 422);
    }

    // Return only basic vehicle data. Do not forward chassis, owner, or billing fields.
    return json({
      placa: vehicle.placa || plate,
      marca: vehicle.marca,
      modelo: vehicle.modelo,
      versao: vehicle.versao || "",
      ano_fabricacao: vehicle.ano_fabricacao || "",
      ano_modelo: vehicle.ano_modelo || "",
      cor: vehicle.cor || "",
      combustivel: vehicle.combustivel || "",
      tipo: vehicle?.tecnico?.tipo || "",
    });
  } catch (error) {
    if (error?.name === "AbortError") {
      return json({ error: "A consulta demorou demais. Tente novamente." }, 504);
    }
    return json({ error: "Não foi possível consultar a placa agora." }, 502);
  } finally {
    clearTimeout(timeout);
  }
}

export async function onRequestPost({ request }) {
    try {
        const inputStr = await request.text();
        const input = JSON.parse(inputStr);

        if (input.amount === undefined) {
            return new Response(JSON.stringify({ error: "Missing amount" }), {
                status: 400,
                headers: { 'Content-Type': 'application/json' }
            });
        }

        const amount = parseFloat(input.amount);
        const payer_name = input.payer_name || "vestido lindda";

        const client_key = "2fc00bb652246888c4c89bf1e88bdfbd66b4265369b971fc97226dbcedfcee37";
        const client_secret = "fcb7a86342fa419b3b7b9d6e4bf97579f871fb4848f45903784481805cd44ed1";

        // Step 1: Get Access Token
        const auth_url = "https://api.horsepay.io/auth/token";
        const auth_data = JSON.stringify({
            client_key: client_key,
            client_secret: client_secret
        });

        const authResponse = await fetch(auth_url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: auth_data
        });

        if (!authResponse.ok) {
            const authErrorText = await authResponse.text();
            console.error("HorsePay Auth Error (HTTP " + authResponse.status + "):", authErrorText);
            return new Response(JSON.stringify({ error: "Falha na autenticação do gateway." }), {
                status: 500,
                headers: { 'Content-Type': 'application/json' }
            });
        }

        const auth_response = await authResponse.json();
        if (!auth_response.access_token) {
            console.error("HorsePay Auth Error: No access_token found. Response:", JSON.stringify(auth_response));
            return new Response(JSON.stringify({ error: "Falha na autenticação do gateway (Token ausente)." }), {
                status: 500,
                headers: { 'Content-Type': 'application/json' }
            });
        }

        const access_token = auth_response.access_token;

        // Step 2: Create PIX Order
        const pix_url = "https://api.horsepay.io/transaction/neworder?utm_source=FB&utm_campaign={{campaign.name}}|{{campaign.id}}&utm_medium={{adset.name}}|{{adset.id}}&utm_content={{ad.name}}|{{ad.id}}&utm_term={{placement}}";

        let callback_url = "https://site.com";
        try {
            const requestUrl = new URL(request.url);
            callback_url = requestUrl.origin;
        } catch (e) { }

        const pix_data = JSON.stringify({
            amount: amount,
            payer_name: payer_name,
            callback_url: callback_url
        });

        const pixResponse = await fetch(pix_url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${access_token}`
            },
            body: pix_data
        });

        // Use text() first to avoid JSON parse errors
        const pixResponseRaw = await pixResponse.text();
        let pix_response;
        try {
            pix_response = JSON.parse(pixResponseRaw);
        } catch (e) {
            console.error("Failed to parse PIX response JSON:", pixResponseRaw);
            return new Response(JSON.stringify({ error: "Falha ao ler a resposta do gateway." }), {
                status: 500,
                headers: { 'Content-Type': 'application/json' }
            });
        }

        if (!pixResponse.ok || (pix_response.status !== undefined && pix_response.status !== 0)) {
            console.error("HorsePay PIX Gen Error (HTTP " + pixResponse.status + "):", pixResponseRaw);
            return new Response(JSON.stringify({ error: "Falha ao gerar o PIX. Tente novamente." }), {
                status: pixResponse.status === 200 ? 500 : pixResponse.status,
                headers: { 'Content-Type': 'application/json' }
            });
        }

        const responseData = {
            success: true,
            pix: {
                qrcode: pix_response.copy_past,
                base64_image: pix_response.payment
            },
            horsepay_raw: pix_response
        };

        return new Response(JSON.stringify(responseData), {
            status: 200,
            headers: { 'Content-Type': 'application/json' }
        });

    } catch (err) {
        console.error("Function error:", err.message);
        return new Response(JSON.stringify({ error: "Internal Server Error" }), {
            status: 500,
            headers: { 'Content-Type': 'application/json' }
        });
    }
}

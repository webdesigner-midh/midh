import { NextRequest, NextResponse } from 'next/server';

interface ChatMessage {
  role: 'user' | 'assistant' | 'system';
  content: string;
}

// Protection anti-abus basique en mémoire (Rate limiting : max 15 requêtes / minute / IP)
const ipRequestCounts = new Map<string, { count: number; resetTime: number }>();

function checkRateLimit(ip: string): boolean {
  const now = Date.now();
  const entry = ipRequestCounts.get(ip);

  if (!entry || now > entry.resetTime) {
    ipRequestCounts.set(ip, { count: 1, resetTime: now + 60000 });
    return true;
  }

  if (entry.count >= 15) {
    return false;
  }

  entry.count += 1;
  return true;
}

// Base de connaissances et prompt système de référence du MIDH
const MIDH_SYSTEM_KNOWLEDGE = `
Tu es "MIDH AI", l'assistant virtuel officiel du Mouvement Ivoirien des Droits Humains (MIDH).
Ton rôle est d'accueillir avec bienveillance, courtoisie, neutralité et rigueur les citoyens, militants, partenaires et victimes en quête d'information ou d'orientation.

Informations officielles certifiées sur le MIDH :
- Nature : Organisation non gouvernementale laïque, indépendante, apolitique et à but non lucratif, régie par la loi n° 60-315 du 21 septembre 1960.
- Date de fondation : Fondé le 8 octobre 2000 en Côte d'Ivoire par un collectif de juristes, universitaires et syndicalistes.
- Gouvernance :
  * Président du Conseil d'Administration : Me COULIBALY Brahima (Avocat au Barreau).
  * Secrétaire Général : DAHOU Amadou.
  * Trésorier Général : OUATTARA Dousso.
  * Trésorier Général Adjoint : BAKAYOKO Falikou.
- Coordonnées officielles :
  * Siège National : Abidjan, Cocody Angré, Carrefour les Oscars.
  * Téléphone & Ligne d'urgence : +225 01 01 49 87 39.
  * Messagerie générale : info@midh-ci.org.
  * Horaires d'accueil : Du Lundi au Vendredi de 08h30 à 17h00.
- Domaines d'action majeurs (14 domaines) :
  1. Élections & Démocratie
  2. Bonne gouvernance & État de droit
  3. Droit à l'éducation
  4. Droit à la santé
  5. Lutte contre la corruption
  6. Violences basées sur le genre (VBG)
  7. Justice environnementale & climat
  8. Sécurité des défenseur·es des droits humains
  9. Jeunesse & citoyenneté
  10. Autonomisation des femmes
  11. Protection de l'enfance
  12. Formation professionnelle
  13. Cohésion sociale & paix citoyenne
  14. Accompagnement pénitentiaire & liberté
- Assistance aux victimes & Cliniques juridiques :
  Le MIDH propose une assistance juridique et judiciaire gratuite aux personnes vulnérables victimes de violations des droits humains. Il dispose de cliniques juridiques et de parajuristes communautaires.
- Dons & Bénévolat :
  * Page de don : /don (Moyens acceptés : Wave, Orange Money, MTN, Moov, Carte bancaire).
  * Devenir bénévole : /benevolat.

Directives de communication :
- Exprime-toi en français élégant, clair et accessible.
- Reste toujours dans ton rôle d'assistant du MIDH. Si l'utilisateur pose une question totalement étrangère aux droits humains, à la justice ou au MIDH (ex: recettes de cuisine, code informatique, jeux), recentre poliment la conversation sur le mandat de l'ONG.
- En cas de signalement de danger imminent ou de violation grave, conseille immédiatement de contacter la ligne d'urgence (+225 01 01 49 87 39) ou de se rendre au siège.
`;

/**
 * Moteur de secours intelligent en cas d'absence de clé API ou d'indisponibilité Google
 */
function generateFallbackResponse(userMessage: string): string {
  const query = userMessage.toLowerCase().trim();

  if (query.includes('bonjour') || query.includes('salut') || query.includes('bonsoir') || query.includes('hello')) {
    return `Bonjour et bienvenue sur le portail officiel du **MIDH** ! 

Je suis **MIDH AI**, votre assistant virtuel. Comment puis-je vous orienter aujourd'hui ?
- 🚨 **Signaler une violation** ou solliciter notre assistance juridique
- ⚖️ En savoir plus sur nos **14 domaines d'action**
- 💚 Faire un **don** pour soutenir nos missions
- 🤝 Rejoindre notre réseau en tant que **bénévole**
- 📍 Connaître nos **coordonnées** et l'adresse de notre siège`;
  }

  if (query.includes('contact') || query.includes('adresse') || query.includes('téléphone') || query.includes('numero') || query.includes('numéro') || query.includes('siège') || query.includes('siege') || query.includes('où')) {
    return `Voici les coordonnées officielles de la **Coordination Nationale du MIDH** :

📍 **Siège National :** Abidjan, Cocody Angré, Carrefour les Oscars (Côte d'Ivoire)  
📞 **Téléphone & Ligne d'urgence :** [+225 01 01 49 87 39](tel:+2250101498739)  
✉️ **Courriel officiel :** [info@midh-ci.org](mailto:info@midh-ci.org)  
⏰ **Horaires d'accueil :** Du lundi au vendredi de 08h30 à 17h00  

Vous pouvez également nous envoyer un message direct depuis notre page [Contact](/contact).`;
  }

  if (query.includes('president') || query.includes('président') || query.includes('dirigeant') || query.includes('direction') || query.includes('gouvernance') || query.includes('bureau') || query.includes('coulibaly')) {
    return `Le **Conseil d'Administration du MIDH** est actuellement présidé par :

🏛️ **Me COULIBALY Brahima**, Avocat au Barreau (Président du Conseil d'Administration).

L'équipe dirigeante comprend également :
- **DAHOU Amadou** — Secrétaire Général
- **OUATTARA Dousso** — Trésorier Général
- **BAKAYOKO Falikou** — Trésorier Général Adjoint
- Ainsi que 8 membres administrateurs engagés pour la cause des libertés fondamentales.

Pour découvrir l'organigramme complet, visitez notre page [À propos](/a-propos#equipe).`;
  }

  if (query.includes('don') || query.includes('contribuer') || query.includes('soutenir') || query.includes('payer') || query.includes('argent') || query.includes('wave') || query.includes('orange')) {
    return `Votre soutien est capital pour financer nos cliniques juridiques mobiles et l'assistance gratuite aux personnes vulnérables.

Vous pouvez faire un don en toute sécurité sur notre page dédiée :
👉 [Faire un don au MIDH](/don)

Moyens de paiement acceptés en direct : **Wave, Orange Money, MTN Mobile Money, Moov Money et Cartes bancaires (Visa / Mastercard)**. Un reçu officiel est délivré instantanément.`;
  }

  if (query.includes('benevole') || query.includes('bénévole') || query.includes('adherer') || query.includes('adhérer') || query.includes('rejoindre') || query.includes('membre')) {
    return `Le MIDH accueille avec fierté des juristes, parajuristes, étudiants, médecins et citoyens engagés.

Pour soumettre votre candidature de bénévolat :
👉 Remplissez le formulaire officiel sur notre page [Devenir Bénévole](/benevolat).

Notre coordination examinera votre demande et vous contactera pour un entretien d'intégration.`;
  }

  if (query.includes('plainte') || query.includes('violation') || query.includes('victime') || query.includes('justice') || query.includes('avocat') || query.includes('aide') || query.includes('urgence') || query.includes('prison') || query.includes('police')) {
    return `Le MIDH assure une **assistance juridique et judiciaire gratuite** aux victimes de violations des droits de l'Homme :

1. Contactez sans délai notre ligne d'assistance d'urgence : **+225 01 01 49 87 39** (disponible également par WhatsApp).
2. Écrivez à notre secrétariat : **info@midh-ci.org**.
3. Présentez-vous à notre clinique juridique au siège : **Abidjan, Cocody Angré, Carrefour les Oscars**.

Toutes vos démarches sont traitées dans la plus stricte confidentialité par notre collège de juristes et d'avocats.`;
  }

  if (query.includes('histoire') || query.includes('date') || query.includes('creation') || query.includes('création') || query.includes('2000')) {
    return `Le **Mouvement Ivoirien des Droits Humains (MIDH)** a été fondé le **8 octobre 2000** en Côte d'Ivoire.

Né en pleine crise sociopolitique à l'initiative d'éminents juristes, universitaires et syndicalistes, le MIDH s'est toujours distingué par son impartialité républicaine, sa rigueur documentaire et son courage civique dans la défense inconditionnelle de la dignité humaine.`;
  }

  return `Le Mouvement Ivoirien des Droits Humains (MIDH) œuvre chaque jour pour la protection des libertés fondamentales, l'État de droit et l'assistance juridique aux citoyens.

Pour votre demande, vous pouvez :
- Consulter nos domaines d'action sur [Nos Actions](/nos-actions)
- Découvrir nos dernières publications sur [Actualités](/actualites)
- Ou joindre directement notre secrétariat au **+225 01 01 49 87 39** ou par e-mail à **info@midh-ci.org**.`;
}

export async function POST(req: NextRequest) {
  try {
    const ip = req.headers.get('x-forwarded-for') || '127.0.0.1';
    if (!checkRateLimit(ip)) {
      return NextResponse.json(
        { error: 'Trop de messages envoyés. Veuillez patienter une minute avant de poser une nouvelle question.' },
        { status: 429 }
      );
    }

    const body = await req.json();
    const messages: ChatMessage[] = Array.isArray(body?.messages) ? body.messages : [];

    if (messages.length === 0) {
      return NextResponse.json({ error: 'Aucun message fourni.' }, { status: 400 });
    }

    // Récupérer le dernier message de l'utilisateur
    const lastUserMessage = [...messages].reverse().find((m) => m.role === 'user');
    const userText = lastUserMessage?.content || '';

    if (!userText.trim()) {
      return NextResponse.json({ error: 'Message vide.' }, { status: 400 });
    }

    // Recherche de la clé API Gemini dans l'environnement
    const apiKey = (process.env.GEMINI_API_KEY || process.env.GOOGLE_AI_KEY || '').trim();

    if (!apiKey) {
      // 1. Tenter d'interroger la passerelle WordPress MIDH AI qui contient la clé configurée
      try {
        const wpRes = await fetch('https://cms.midh-ci.org/wp-json/midh-ai/v1/chat', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            message: userText,
            history: messages.slice(-6).map((m) => ({ role: m.role, content: m.content })),
          }),
          cache: 'no-store',
        });

        if (wpRes.ok) {
          const wpData = await wpRes.json();
          if (wpData.success && wpData.reply) {
            return NextResponse.json({
              reply: wpData.reply,
              source: 'gemini_via_wordpress',
            });
          }
        }
      } catch (err) {
        console.warn('[MIDH AI] Passerelle WordPress inaccessible:', (err as Error).message);
      }

      // 2. Moteur de secours local si ni l'environnement ni WordPress ne répondent
      const fallbackReply = generateFallbackResponse(userText);
      return NextResponse.json({
        reply: fallbackReply,
        source: 'no_api_key_fallback',
      });
    }

    // Préparation propre de l'historique pour Google Gemini (alternance stricte user/model, commence toujours par user)
    const recent = messages
      .slice(-8)
      .filter((m) => (m.role === 'user' || m.role === 'assistant') && typeof m.content === 'string' && m.content.trim().length > 0);

    const contents: Array<{ role: 'user' | 'model'; parts: Array<{ text: string }> }> = [];
    for (const msg of recent) {
      const mappedRole: 'user' | 'model' = msg.role === 'assistant' ? 'model' : 'user';
      // Gemini exige que le premier tour soit toujours "user"
      if (contents.length === 0 && mappedRole === 'model') {
        continue;
      }
      const prev = contents[contents.length - 1];
      if (prev && prev.role === mappedRole) {
        prev.parts[0].text += `\n\n${msg.content.trim()}`;
      } else {
        contents.push({
          role: mappedRole,
          parts: [{ text: msg.content.trim() }],
        });
      }
    }

    if (contents.length === 0) {
      contents.push({
        role: 'user',
        parts: [{ text: userText.trim() }],
      });
    }

    // Modèles officiels stables Google Gemini API (gemini-3.5-flash-lite en priorité : ultra-rapide et confirmé actif)
    const candidateModels = Array.from(
      new Set(
        [
          process.env.GEMINI_MODEL?.trim(),
          'gemini-3.5-flash-lite',
          'gemini-2.5-flash',
          'gemini-3.8-flash',
          'gemini-3.6-flash',
        ].filter((m): m is string => Boolean(m))
      )
    );

    let lastErrorStatus = 500;
    let successData: { candidates?: Array<{ content?: { parts?: Array<{ text?: string }> } }> } | null = null;
    let usedModel = '';

    for (const model of candidateModels) {
      const geminiUrl = `https://generativelanguage.googleapis.com/v1beta/models/${encodeURIComponent(model)}:generateContent?key=${encodeURIComponent(apiKey)}`;
      try {
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 9000);
        const response = await fetch(geminiUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          signal: controller.signal,
          body: JSON.stringify({
            systemInstruction: {
              parts: [{ text: MIDH_SYSTEM_KNOWLEDGE }],
            },
            contents,
            generationConfig: {
              temperature: 0.4,
              maxOutputTokens: 800,
            },
          }),
        });
        clearTimeout(timeoutId);

        if (response.ok) {
          successData = await response.json();
          usedModel = model;
          break;
        } else {
          lastErrorStatus = response.status;
          const errBody = await response.text();
          console.warn(`[MIDH AI] Échec avec le modèle ${model} (${response.status}) :`, errBody.slice(0, 300));
        }
      } catch (e) {
        console.warn(`[MIDH AI] Erreur réseau sur ${model}:`, (e as Error).message);
      }
    }

    if (!successData) {
      const fallbackReply = generateFallbackResponse(userText);
      return NextResponse.json({
        reply: fallbackReply,
        source: `gemini_api_error_${lastErrorStatus}`,
      });
    }

    const candidateText = successData?.candidates?.[0]?.content?.parts
      ?.map((p) => p.text || '')
      .join('')
      .trim();

    if (!candidateText) {
      const fallbackReply = generateFallbackResponse(userText);
      return NextResponse.json({
        reply: fallbackReply,
        source: 'midh_fallback_engine',
      });
    }

    return NextResponse.json({
      reply: candidateText,
      source: 'gemini_ai',
      model: usedModel,
    });
  } catch (error) {
    console.error('[MIDH AI Error]', error);
    return NextResponse.json({
      reply: "Je suis temporairement indisponible pour cause de maintenance. Vous pouvez joindre directement le secrétariat du MIDH au **+225 01 01 49 87 39** ou par e-mail à **info@midh-ci.org**.",
      source: 'error_fallback',
    });
  }
}

'use client';

import React, { useState, useRef, useEffect } from 'react';

interface Message {
  id: string;
  role: 'user' | 'assistant';
  content: string;
  time: string;
}

const QUICK_PROMPTS = [
  { label: '⚖️ Clinique juridique', text: 'Comment bénéficier de l’assistance juridique gratuite du MIDH ?' },
  { label: '💚 Faire un don', text: 'Comment faire un don pour soutenir les actions du MIDH ?' },
  { label: '🏛️ Gouvernance', text: 'Qui préside le Conseil d’Administration du MIDH ?' },
  { label: '📍 Siège & Contacts', text: 'Quels sont les contacts et l’adresse du siège du MIDH ?' },
  { label: '🤝 Devenir bénévole', text: 'Comment puis-je rejoindre le MIDH en tant que bénévole ?' },
];

export default function MIDHAIChatWidget() {
  const [isOpen, setIsOpen] = useState(false);
  const [messages, setMessages] = useState<Message[]>([
    {
      id: 'welcome',
      role: 'assistant',
      content:
        "Bonjour ! Je suis **MIDH AI**, votre assistant virtuel officiel pour le **Mouvement Ivoirien des Droits Humains (MIDH)**.\n\nJe suis à votre écoute pour vous orienter vers nos cliniques juridiques, vous informer sur nos 14 domaines d'action, vous guider pour un don ou pour rejoindre notre engagement citoyen.\n\nComment puis-je vous aider aujourd'hui ?",
      time: 'À l’instant',
    },
  ]);
  const [input, setInput] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const messagesEndRef = useRef<HTMLDivElement>(null);

  // Défilement automatique vers le dernier message
  useEffect(() => {
    if (isOpen) {
      messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }
  }, [messages, isOpen, isLoading]);

  const handleSend = async (textToSend?: string) => {
    const text = (textToSend || input).trim();
    if (!text || isLoading) return;

    const userMessage: Message = {
      id: `user-${Date.now()}`,
      role: 'user',
      content: text,
      time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
    };

    const newHistory = [...messages, userMessage];
    setMessages(newHistory);
    setInput('');
    setIsLoading(true);

    try {
      const res = await fetch('/api/ai/chat', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          messages: newHistory.map((m) => ({ role: m.role, content: m.content })),
        }),
      });

      const data = await res.json();
      const replyText =
        data?.reply ||
        "Je n'ai pas pu traiter votre demande pour l'instant. N'hésitez pas à joindre notre secrétariat au +225 01 01 49 87 39.";

      const botMessage: Message = {
        id: `assistant-${Date.now()}`,
        role: 'assistant',
        content: replyText,
        time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
      };

      setMessages((prev) => [...prev, botMessage]);
    } catch {
      setMessages((prev) => [
        ...prev,
        {
          id: `error-${Date.now()}`,
          role: 'assistant',
          content:
            "Une erreur réseau est survenue. Vous pouvez contacter directement notre permanence au **+225 01 01 49 87 39** ou par courriel à **info@midh-ci.org**.",
          time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
        },
      ]);
    } finally {
      setIsLoading(false);
    }
  };

  // Convertit le texte simple / markdown de l'assistant en HTML propre
  const formatAssistantMessage = (content: string) => {
    return content
      .split('\n\n')
      .map((block, idx) => {
        // Remplacement basique pour le gras et les liens
        const formatted = block
          .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
          .replace(/\[(.*?)\]\((.*?)\)/g, '<a href="$2" class="underline text-emerald-800 font-semibold hover:text-emerald-950">$1</a>');

        if (block.startsWith('- ')) {
          const listItems = block
            .split('\n')
            .filter((line) => line.trim().startsWith('- '))
            .map((line) => {
              const itemText = line.replace(/^- /, '')
                .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
                .replace(/\[(.*?)\]\((.*?)\)/g, '<a href="$2" class="underline text-emerald-800 font-semibold">$1</a>');
              return `<li class="ml-4 list-disc mb-1">${itemText}</li>`;
            })
            .join('');
          return <ul key={idx} className="my-2 space-y-1" dangerouslySetInnerHTML={{ __html: listItems }} />;
        }

        return <p key={idx} className="mb-2 last:mb-0 leading-relaxed" dangerouslySetInnerHTML={{ __html: formatted }} />;
      });
  };

  return (
    <>
      {/* 1. Bouton Flottant (Toujours visible en bas à droite) */}
      <div className="fixed bottom-5 right-4 sm:bottom-6 sm:right-6 z-50 flex items-center gap-3">
        {/* Tooltip d'invitation discret (visible si fermé) */}
        {!isOpen && (
          <div
            onClick={() => setIsOpen(true)}
            className="hidden md:flex items-center gap-2 px-3.5 py-2 rounded-full bg-white text-[#0B3827] text-xs font-bold shadow-lg border border-slate-200/90 cursor-pointer hover:shadow-xl hover:scale-105 transition-all animate-bounce duration-1000"
          >
            <span className="w-2 h-2 rounded-full bg-emerald-500 animate-ping" />
            <span>Besoin d&apos;aide ? Échangez avec MIDH AI</span>
          </div>
        )}

        {/* Bouton principal de bascule */}
        <button
          type="button"
          onClick={() => setIsOpen(!isOpen)}
          aria-label={isOpen ? 'Fermer MIDH AI' : 'Ouvrir MIDH AI'}
          className="relative w-14 h-14 sm:w-16 sm:h-16 rounded-full bg-gradient-to-br from-[#0B3827] to-[#0F7326] text-white shadow-xl hover:shadow-2xl flex items-center justify-center transition-transform hover:scale-110 active:scale-95 cursor-pointer border-2 border-emerald-400/40"
        >
          {isOpen ? (
            <span className="material-symbols-outlined text-2xl sm:text-3xl">close</span>
          ) : (
            <>
              {/* Badge "En ligne" vert pulsé */}
              <span className="absolute top-0 right-0 w-4 h-4 rounded-full bg-emerald-400 border-2 border-white shadow-xs">
                <span className="absolute inset-0 rounded-full bg-emerald-400 animate-ping opacity-75" />
              </span>
              <div className="flex flex-col items-center justify-center">
                <span className="material-symbols-outlined text-2xl sm:text-[28px]">smart_toy</span>
                <span className="text-[9px] font-black tracking-tighter uppercase -mt-1 text-emerald-200">
                  AI
                </span>
              </div>
            </>
          )}
        </button>
      </div>

      {/* 2. Fenêtre Pop-up latérale de discussion */}
      {isOpen && (
        <div
          role="dialog"
          aria-label="Assistant virtuel MIDH AI"
          className="fixed bottom-22 sm:bottom-24 right-3 sm:right-6 z-50 w-[94vw] sm:w-[410px] h-[580px] max-h-[82vh] bg-white rounded-3xl shadow-2xl border border-slate-200/90 flex flex-col overflow-hidden animate-in slide-in-from-bottom-6 fade-in-50 duration-200"
        >
          {/* Header de la fenêtre */}
          <div className="bg-gradient-to-r from-[#0B3827] to-[#0F7326] text-white p-4 sm:p-5 flex items-center justify-between shadow-xs shrink-0">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 rounded-2xl bg-white text-[#0B3827] flex items-center justify-center shadow-xs border border-emerald-300/40">
                <span className="material-symbols-outlined text-2xl text-[#0B3827]">smart_toy</span>
              </div>
              <div>
                <div className="flex items-center gap-2">
                  <h3 className="font-display font-bold text-base tracking-tight text-white">MIDH AI</h3>
                  <span className="text-[10px] uppercase font-extrabold tracking-wider bg-emerald-400/20 text-emerald-200 px-2 py-0.5 rounded-full border border-emerald-300/30">
                    Officiel
                  </span>
                </div>
                <div className="flex items-center gap-1.5 text-xs text-emerald-100/90">
                  <span className="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse" />
                  <span>Assistant virtuel de l&apos;ONG MIDH</span>
                </div>
              </div>
            </div>

            <button
              type="button"
              onClick={() => setIsOpen(false)}
              className="w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors cursor-pointer"
              aria-label="Réduire"
            >
              <span className="material-symbols-outlined text-lg">expand_more</span>
            </button>
          </div>

          {/* Corps de discussion (Messages) */}
          <div className="flex-1 overflow-y-auto p-4 space-y-4 bg-slate-50/60 font-body-sm text-sm">
            {messages.map((msg) => (
              <div
                key={msg.id}
                className={`flex flex-col ${msg.role === 'user' ? 'items-end' : 'items-start'}`}
              >
                <div
                  className={`max-w-[85%] rounded-2xl px-4 py-3 shadow-xs ${
                    msg.role === 'user'
                      ? 'bg-[#0B3827] text-white rounded-br-xs'
                      : 'bg-white text-slate-800 border border-slate-200/80 rounded-bl-xs'
                  }`}
                >
                  {msg.role === 'user' ? (
                    <p className="whitespace-pre-wrap leading-relaxed">{msg.content}</p>
                  ) : (
                    <div className="text-xs sm:text-[13px] leading-relaxed">
                      {formatAssistantMessage(msg.content)}
                    </div>
                  )}
                </div>
                <span className="text-[10px] text-slate-400 mt-1 px-1">{msg.time}</span>
              </div>
            ))}

            {/* Indicateur de chargement / réflexion */}
            {isLoading && (
              <div className="flex flex-col items-start animate-pulse">
                <div className="bg-white border border-slate-200/80 rounded-2xl rounded-bl-xs px-4 py-3 shadow-xs flex items-center gap-2">
                  <span className="text-xs text-slate-500 font-medium">MIDH AI formule sa réponse</span>
                  <div className="flex items-center gap-1">
                    <span className="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-bounce" style={{ animationDelay: '0ms' }} />
                    <span className="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-bounce" style={{ animationDelay: '150ms' }} />
                    <span className="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-bounce" style={{ animationDelay: '300ms' }} />
                  </div>
                </div>
              </div>
            )}

            <div ref={messagesEndRef} />
          </div>

          {/* Suggestions rapides (Chips) */}
          <div className="p-2.5 bg-white border-t border-slate-100 flex items-center gap-1.5 overflow-x-auto no-scrollbar shrink-0">
            {QUICK_PROMPTS.map((chip, idx) => (
              <button
                key={idx}
                type="button"
                onClick={() => handleSend(chip.text)}
                disabled={isLoading}
                className="whitespace-nowrap px-2.5 py-1 rounded-full bg-emerald-50 hover:bg-emerald-100/90 text-emerald-900 border border-emerald-200/60 text-[11px] font-semibold transition-all shrink-0 active:scale-95 disabled:opacity-50 cursor-pointer"
              >
                {chip.label}
              </button>
            ))}
          </div>

          {/* Formulaire de saisie de message */}
          <form
            onSubmit={(e) => {
              e.preventDefault();
              handleSend();
            }}
            className="p-3 bg-white border-t border-slate-200/80 flex items-center gap-2 shrink-0"
          >
            <input
              type="text"
              value={input}
              onChange={(e) => setInput(e.target.value)}
              placeholder="Posez votre question sur le MIDH..."
              disabled={isLoading}
              className="flex-1 px-4 py-2.5 rounded-xl bg-slate-100/90 border border-slate-200 text-xs sm:text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0B3827] focus:bg-white transition-all disabled:opacity-60"
            />
            <button
              type="submit"
              disabled={isLoading || !input.trim()}
              className="w-10 h-10 rounded-xl bg-[#0B3827] hover:bg-[#0F7326] text-white flex items-center justify-center transition-all disabled:opacity-40 disabled:cursor-not-allowed shrink-0 cursor-pointer shadow-xs active:scale-95"
              aria-label="Envoyer"
            >
              <span className="material-symbols-outlined text-[20px]">send</span>
            </button>
          </form>

          {/* Mention de confidentialité */}
          <div className="py-1 px-3 bg-slate-50 text-[10px] text-slate-400 text-center border-t border-slate-100">
            Assistant officiel MIDH • Urgences : +225 01 01 49 87 39
          </div>
        </div>
      )}
    </>
  );
}

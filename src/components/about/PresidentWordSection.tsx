'use client';

import React from 'react';
import { MIDHPresidentWord } from '@/types/wordpress';

interface PresidentWordSectionProps {
  presidentWord?: MIDHPresidentWord;
}

export default function PresidentWordSection({ presidentWord }: PresidentWordSectionProps) {
  const title = presidentWord?.title || 'Le Mot du Président';
  const badge = presidentWord?.badge || 'Message Institutionnel';
  const quote =
    presidentWord?.quote ||
    "Défendre la dignité humaine n'est pas un vain mot, c'est un combat quotidien pour la justice, l'égalité et l'État de droit en Côte d'Ivoire.";
  const content =
    presidentWord?.content ||
    "Depuis sa création le 8 octobre 2000, le Mouvement Ivoirien des Droits Humains (MIDH) s'est tenu aux côtés des plus vulnérables, bravant les crises pour faire résonner la voix de la justice et du droit. Aujourd'hui plus que jamais, notre détermination reste inébranlable pour bâtir une société équitable, respectueuse des libertés fondamentales de chaque citoyenne et citoyen.";
  const presidentName = presidentWord?.presidentName || 'Me COULIBALY Brahima';
  const presidentRole = presidentWord?.presidentRole || "Président du Conseil d'Administration";
  const presidentSubRole = presidentWord?.presidentSubRole || 'Avocat au Barreau';
  const photoUrl =
    presidentWord?.photoUrl ||
    'https://cms.midh-ci.org/wp-content/uploads/2026/10/WhatsApp-Image-2026-10-14-at-15.21.15-2.webp';
  const imagePosition = presidentWord?.imagePosition === 'right' ? 'right' : 'left';
  const signatureNote = presidentWord?.signatureNote || "Mandat 2024 – Présent • Abidjan, Côte d'Ivoire";

  return (
    <section className="bg-surface-container-lowest p-6 sm:p-10 md:p-12 rounded-2xl sm:rounded-3xl border border-outline-variant/30 shadow-sm relative overflow-hidden">
      {/* Ornement de fond discret */}
      <div className="absolute -top-12 -right-12 w-48 h-48 bg-emerald-500/5 rounded-full blur-2xl pointer-events-none" />

      <div
        className={`flex flex-col gap-8 lg:gap-12 items-center ${
          imagePosition === 'right' ? 'lg:flex-row-reverse' : 'lg:flex-row'
        }`}
      >
        {/* Colonne Photo du Président */}
        <div className="w-full lg:w-5/12 shrink-0 flex flex-col items-center">
          <div className="relative w-full max-w-sm sm:max-w-md rounded-2xl sm:rounded-3xl overflow-hidden border-2 border-emerald-900/10 shadow-lg bg-gradient-to-b from-slate-100 to-slate-200 group">
            <div className="relative aspect-[4/5] w-full overflow-hidden">
              <img
                src={photoUrl}
                alt={`${presidentName} — ${presidentRole}`}
                className="w-full h-full object-cover object-top group-hover:scale-[1.02] transition-transform duration-500 ease-out"
                loading="lazy"
              />
              <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-black/15 to-transparent pointer-events-none" />

              {/* Cartouche superposée au bas du portrait */}
              <div className="absolute bottom-4 left-4 right-4 text-white">
                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider bg-emerald-700/90 backdrop-blur-md shadow-xs mb-2">
                  <span className="w-1.5 h-1.5 rounded-full bg-emerald-300 animate-pulse" />
                  {presidentRole}
                </span>
                <h4 className="font-display text-lg sm:text-xl font-bold leading-tight drop-shadow-sm">
                  {presidentName}
                </h4>
                <p className="text-xs text-emerald-100/90 font-medium">{presidentSubRole}</p>
              </div>
            </div>
          </div>
          <span className="mt-3 text-[11px] text-slate-500 font-medium text-center">
            {signatureNote}
          </span>
        </div>

        {/* Colonne Discours / Contenu */}
        <div className="w-full lg:w-7/12 flex flex-col gap-5 text-on-surface">
          {/* Badge & Titre de la section */}
          <div className="flex flex-col gap-2.5">
            <div className="inline-flex items-center gap-2 self-start px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200/60 text-emerald-800 text-xs font-semibold tracking-wide uppercase">
              <span className="material-symbols-outlined text-[15px] text-emerald-700">format_quote</span>
              <span>{badge}</span>
            </div>
            <h2 className="font-display text-2xl sm:text-3xl md:text-4xl text-[#0B3827] font-bold tracking-tight leading-tight">
              {title}
            </h2>
          </div>

          {/* Citation mise en valeur */}
          <blockquote className="relative p-5 sm:p-6 rounded-2xl bg-gradient-to-r from-emerald-50/80 via-white to-emerald-50/40 border-l-4 border-[#0B3827] shadow-xs">
            <span className="material-symbols-outlined text-3xl sm:text-4xl text-emerald-700/30 absolute -top-2 left-3 select-none">
              format_quote
            </span>
            <p className="font-body-md text-base sm:text-lg text-[#0B3827] font-semibold italic leading-relaxed pt-2">
              « {quote} »
            </p>
          </blockquote>

          {/* Texte complet */}
          <div className="space-y-4 text-sm sm:text-base text-slate-700 leading-relaxed font-body-md">
            {content.split('\n\n').map((paragraph, idx) => (
              <p key={idx}>{paragraph}</p>
            ))}
          </div>

          {/* Signature solennelle */}
          <div className="pt-4 border-t border-slate-200/60 flex items-center justify-between gap-4 flex-wrap">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 rounded-full bg-[#0B3827] text-white flex items-center justify-center font-bold text-sm shadow-xs">
                <span className="material-symbols-outlined text-[20px]">gavel</span>
              </div>
              <div className="flex flex-col">
                <span className="text-sm font-bold text-[#0B3827]">{presidentName}</span>
                <span className="text-xs text-slate-500 font-medium">
                  {presidentRole} • {presidentSubRole}
                </span>
              </div>
            </div>

            <div className="inline-flex items-center gap-1.5 text-xs text-emerald-800 font-semibold bg-emerald-50 px-3 py-1.5 rounded-lg border border-emerald-200/50">
              <span className="material-symbols-outlined text-[16px]">verified</span>
              <span>Direction officielle MIDH</span>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
}

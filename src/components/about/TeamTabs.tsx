'use client';

import React, { useState } from 'react';
import { MIDHTeamMember } from '@/types/wordpress';

interface TeamTabsProps {
  team: MIDHTeamMember[];
}

export default function TeamTabs({ team }: TeamTabsProps) {
  const [activeTab, setActiveTab] = useState<'actuel' | 'ancien'>('actuel');

  const currentTeam = team.filter((m) => m.mandateStatus !== 'ancien');
  const formerTeam = team.filter((m) => m.mandateStatus === 'ancien');

  // Classification statutaire officielle
  // 1. Président du Conseil d'Administration
  const president = currentTeam.find(
    (m) =>
      /pr[eé]sident/i.test(m.role) ||
      /pr[eé]sident/i.test(m.fullName) ||
      m.order === 1
  );

  // 2. Bureau Exécutif / Coordination (Secrétaire Général, Trésorier Général, Trésorier Général Adjoint)
  const executiveBureau = currentTeam.filter((m) => {
    if (president && m.id === president.id) return false;
    return (
      /secr[eé]taire/i.test(m.role) ||
      /tr[eé]sorier/i.test(m.role) ||
      /coordination/i.test(m.role) ||
      m.order === 2 ||
      m.order === 3 ||
      m.order === 4
    );
  }).sort((a, b) => a.order - b.order);

  // 3. Collège des Membres du Conseil d'Administration
  const boardMembers = currentTeam.filter((m) => {
    if (president && m.id === president.id) return false;
    if (executiveBureau.some((b) => b.id === m.id)) return false;
    return true;
  }).sort((a, b) => a.order - b.order);

  // Génération d'initiales soignées
  const getInitials = (name: string) => {
    const cleaned = name.replace(/^Me\s+/i, '').trim();
    const parts = cleaned.split(/\s+/);
    if (parts.length >= 2) {
      return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return cleaned.slice(0, 2).toUpperCase();
  };

  return (
    <div className="flex flex-col gap-8 sm:gap-10">
      {/* En-tête avec Titre à gauche et Sélecteur d'onglets à droite */}
      <div className="flex flex-col md:flex-row md:items-end justify-between gap-6 pb-4 border-b border-slate-200/60">
        <div className="max-w-2xl flex flex-col gap-2">
          <div className="inline-flex items-center gap-2 self-start px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200/60 text-emerald-800 text-xs font-semibold tracking-wide uppercase">
            <span className="material-symbols-outlined text-[15px] text-emerald-700">account_tree</span>
            <span>Organigramme Statutaire</span>
          </div>
          <h2 className="font-display text-2xl sm:text-3xl lg:text-4xl text-[#0B3827] font-bold tracking-tight">
            {activeTab === 'actuel'
              ? 'Conseil d’Administration & Gouvernance'
              : 'Anciennes équipes dirigeantes & Mandats passés'}
          </h2>
          <p className="font-body-md text-xs sm:text-sm text-slate-600 leading-relaxed">
            {activeTab === 'actuel'
              ? "Organigramme officiel des instances dirigeantes du MIDH, garant de la conformité statutaire et de l'orientation morale de l'ONG."
              : 'Historique des personnalités et équipes ayant présidé et administré les instances du MIDH depuis l’an 2000.'}
          </p>
        </div>

        {/* Sélecteur d'onglets */}
        <div className="inline-flex p-1.5 rounded-2xl bg-slate-100/90 border border-slate-200/80 shadow-xs self-start md:self-auto shrink-0">
          <button
            type="button"
            onClick={() => setActiveTab('actuel')}
            className={`flex items-center gap-2 px-4 sm:px-5 py-2.5 rounded-xl font-bold text-xs sm:text-sm transition-all duration-200 cursor-pointer ${
              activeTab === 'actuel'
                ? 'bg-[#0B3827] text-white shadow-md'
                : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'
            }`}
          >
            <span
              className={`w-2 h-2 rounded-full ${
                activeTab === 'actuel' ? 'bg-emerald-400 animate-pulse' : 'bg-slate-400'
              }`}
            />
            <span>Direction actuelle</span>
            <span
              className={`text-[11px] px-2 py-0.5 rounded-full font-semibold ${
                activeTab === 'actuel'
                  ? 'bg-white/20 text-emerald-100'
                  : 'bg-slate-200 text-slate-700'
              }`}
            >
              {currentTeam.length}
            </span>
          </button>

          <button
            type="button"
            onClick={() => setActiveTab('ancien')}
            className={`flex items-center gap-2 px-4 sm:px-5 py-2.5 rounded-xl font-bold text-xs sm:text-sm transition-all duration-200 cursor-pointer ${
              activeTab === 'ancien'
                ? 'bg-[#0B3827] text-white shadow-md'
                : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'
            }`}
          >
            <span className="material-symbols-outlined text-base">history</span>
            <span>Anciennes équipes</span>
            {formerTeam.length > 0 && (
              <span
                className={`text-[11px] px-2 py-0.5 rounded-full font-semibold ${
                  activeTab === 'ancien'
                    ? 'bg-white/20 text-emerald-100'
                    : 'bg-slate-200 text-slate-700'
                }`}
              >
                {formerTeam.length}
              </span>
            )}
          </button>
        </div>
      </div>

      {activeTab === 'actuel' ? (
        <div className="flex flex-col gap-12 sm:gap-16 animate-in fade-in-50 duration-300">
          
          {/* ========================================================
              PARTIE 1 : SCHÉMA ARBORESCENT DE L'ORGANIGRAMME (Sans photos)
              ======================================================== */}
          <div className="w-full bg-gradient-to-b from-slate-50 via-white to-slate-50/50 border border-slate-200/90 rounded-3xl p-6 sm:p-10 md:p-12 shadow-sm relative overflow-hidden">
            {/* Titre & Sous-titre du Schéma */}
            <div className="text-center max-w-xl mx-auto mb-8 sm:mb-12">
              <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-100/70 text-emerald-800 text-[11px] font-bold uppercase tracking-wider mb-2">
                <span className="material-symbols-outlined text-sm">hub</span>
                <span>Structure Hiérarchique &amp; Organes Statutaires</span>
              </span>
              <h3 className="font-display text-xl sm:text-2xl font-bold text-[#0B3827]">
                Organigramme du Conseil d&apos;Administration
              </h3>
              <p className="text-xs sm:text-sm text-slate-500 mt-1">
                Articulation officielle entre la Présidence, le Bureau Exécutif et les Administrateurs.
              </p>
            </div>

            {/* Arborescence Visuelle */}
            <div className="flex flex-col items-center w-full max-w-5xl mx-auto">
              
              {/* NIVEAU 1 : PRÉSIDENCE DU CA */}
              {president && (
                <div className="flex flex-col items-center w-full">
                  <div className="relative group w-full max-w-md bg-gradient-to-br from-[#0B3827] to-[#138A2E] text-white p-5 sm:p-6 rounded-2xl shadow-md border-2 border-emerald-400/40 text-center hover:shadow-xl transition-all">
                    <div className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/20 backdrop-blur-md text-[10px] font-bold uppercase tracking-wider text-emerald-100 mb-2">
                      <span className="material-symbols-outlined text-xs">gavel</span>
                      <span>Présidence du Conseil d&apos;Administration</span>
                    </div>
                    <h4 className="font-display text-lg sm:text-xl font-bold tracking-tight text-white">
                      {president.fullName}
                    </h4>
                    <p className="text-emerald-100 text-xs sm:text-sm font-semibold mt-0.5">
                      {president.role}
                    </p>
                    <div className="mt-3 pt-2.5 border-t border-white/20 text-[11px] text-emerald-200 font-medium flex items-center justify-center gap-2">
                      <span className="w-1.5 h-1.5 rounded-full bg-emerald-300 animate-pulse" />
                      <span>{president.mandatePeriod || 'Mandat 2024 – Présent'}</span>
                    </div>
                  </div>

                  {/* Ligne verticale de liaison vers Niveau 2 */}
                  <div className="flex flex-col items-center">
                    <div className="w-0.5 h-8 bg-emerald-700/60" />
                    <div className="w-2.5 h-2.5 rounded-full bg-emerald-700 ring-4 ring-emerald-100" />
                    <div className="w-0.5 h-6 bg-emerald-700/60" />
                  </div>
                </div>
              )}

              {/* NIVEAU 2 : BUREAU EXÉCUTIF (3 Postes Clés) */}
              {executiveBureau.length > 0 && (
                <div className="flex flex-col items-center w-full">
                  {/* Badge d'échelon */}
                  <div className="px-3 py-1 rounded-full bg-emerald-100 text-emerald-900 border border-emerald-300 text-[11px] font-bold tracking-wider uppercase mb-4 shadow-2xs">
                    Bureau Exécutif &amp; Coordination
                  </div>

                  {/* Branche horizontale de distribution */}
                  <div className="relative w-full max-w-4xl">
                    <div className="hidden md:block absolute top-0 left-[16%] right-[16%] h-0.5 bg-emerald-700/40" />
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-6 pt-0 md:pt-4">
                      {executiveBureau.map((exec) => (
                        <div
                          key={exec.id}
                          className="relative flex flex-col items-center bg-white rounded-xl p-4 sm:p-5 border-2 border-emerald-800/20 hover:border-emerald-700 shadow-xs hover:shadow-md transition-all text-center group"
                        >
                          {/* Connecteur vertical individuel (Desktop) */}
                          <div className="hidden md:block absolute -top-4 left-1/2 -translate-x-1/2 w-0.5 h-4 bg-emerald-700/40" />
                          
                          <div className="w-8 h-8 rounded-lg bg-emerald-50 text-[#0B3827] flex items-center justify-center font-bold text-xs mb-2 border border-emerald-200">
                            {getInitials(exec.fullName)}
                          </div>
                          <span className="text-[10px] font-bold uppercase tracking-wider text-emerald-800 bg-emerald-50/80 px-2 py-0.5 rounded-md mb-1.5 border border-emerald-100">
                            {exec.role}
                          </span>
                          <h5 className="font-bold text-sm sm:text-base text-[#0B3827] group-hover:text-emerald-700 transition-colors">
                            {exec.fullName}
                          </h5>
                          <p className="text-[11px] text-slate-500 mt-1">
                            {exec.mandatePeriod || '2024 – Présent'}
                          </p>
                        </div>
                      ))}
                    </div>
                  </div>

                  {/* Ligne verticale de liaison vers Niveau 3 */}
                  <div className="flex flex-col items-center mt-6">
                    <div className="w-0.5 h-8 bg-slate-300" />
                    <div className="w-2.5 h-2.5 rounded-full bg-slate-400 ring-4 ring-slate-100" />
                    <div className="w-0.5 h-6 bg-slate-300" />
                  </div>
                </div>
              )}

              {/* NIVEAU 3 : COLLÈGE DES MEMBRES DU CONSEIL D'ADMINISTRATION */}
              {boardMembers.length > 0 && (
                <div className="flex flex-col items-center w-full">
                  {/* Badge d'échelon */}
                  <div className="px-3 py-1 rounded-full bg-slate-100 text-slate-700 border border-slate-300 text-[11px] font-bold tracking-wider uppercase mb-6 shadow-2xs">
                    Membres Administrateurs du Conseil d&apos;Administration
                  </div>

                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4 w-full max-w-4xl">
                    {boardMembers.map((member) => (
                      <div
                        key={member.id}
                        className="bg-white rounded-xl p-3 sm:p-3.5 border border-slate-200 hover:border-emerald-600/50 shadow-2xs hover:shadow-xs transition-all text-center flex flex-col items-center justify-between group"
                      >
                        <div className="w-7 h-7 rounded-md bg-slate-100 text-slate-700 flex items-center justify-center font-bold text-[10px] mb-2 group-hover:bg-emerald-50 group-hover:text-emerald-900 transition-colors">
                          {getInitials(member.fullName)}
                        </div>
                        <h6 className="font-bold text-xs sm:text-sm text-[#0B3827] group-hover:text-emerald-700 transition-colors leading-tight">
                          {member.fullName}
                        </h6>
                        <span className="text-[10px] text-emerald-800 font-medium mt-1">
                          Administrateur
                        </span>
                      </div>
                    ))}
                  </div>
                </div>
              )}
            </div>
          </div>


          {/* ========================================================
              PARTIE 2 : LISTE COMPLÈTE & DÉTAILLÉE DES 12 MEMBRES
              (Noms, Prénoms, Fonctions, Rôles & Mandats - Sans photos)
              ======================================================== */}
          <div className="flex flex-col gap-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200">
              <div>
                <h3 className="font-display text-xl sm:text-2xl font-bold text-[#0B3827]">
                  Liste officielle des Membres du Conseil d&apos;Administration
                </h3>
                <p className="text-xs sm:text-sm text-slate-500 mt-0.5">
                  Répertoire statutaire certifié des 12 membres en fonction.
                </p>
              </div>
              <span className="text-xs font-semibold px-3 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200/60 self-start sm:self-auto">
                12 Administrateurs en exercice
              </span>
            </div>

            {/* Grille détaillée des fiches membres */}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 sm:gap-6">
              {currentTeam.map((member, index) => {
                const isPresident = member.id === president?.id || member.order === 1;
                const isBureau = executiveBureau.some((b) => b.id === member.id);

                return (
                  <div
                    key={member.id}
                    className={`rounded-2xl p-5 sm:p-6 border transition-all flex flex-col justify-between group ${
                      isPresident
                        ? 'bg-gradient-to-br from-emerald-50/80 via-white to-emerald-50/30 border-emerald-700/40 shadow-sm'
                        : isBureau
                        ? 'bg-white border-emerald-800/20 hover:border-emerald-700/40 shadow-xs hover:shadow-sm'
                        : 'bg-white border-slate-200 hover:border-slate-300 shadow-2xs hover:shadow-xs'
                    }`}
                  >
                    <div>
                      {/* En-tête de la carte */}
                      <div className="flex items-center justify-between gap-3 mb-4">
                        <div
                          className={`w-11 h-11 rounded-xl flex items-center justify-center font-bold text-sm border ${
                            isPresident
                              ? 'bg-[#0B3827] text-white border-emerald-600'
                              : isBureau
                              ? 'bg-emerald-50 text-[#0B3827] border-emerald-200 group-hover:bg-[#0B3827] group-hover:text-white transition-colors'
                              : 'bg-slate-100 text-slate-700 border-slate-200 group-hover:bg-emerald-50 group-hover:text-emerald-900 transition-colors'
                          }`}
                        >
                          {getInitials(member.fullName)}
                        </div>

                        <div className="flex items-center gap-1.5">
                          <span className="text-[10px] font-bold text-slate-400 bg-slate-100 px-2 py-0.5 rounded-md">
                            N° {index + 1}
                          </span>
                          <span
                            className={`text-[10px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full border ${
                              isPresident
                                ? 'bg-emerald-100 text-emerald-900 border-emerald-300'
                                : isBureau
                                ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                : 'bg-slate-50 text-slate-600 border-slate-200'
                            }`}
                          >
                            {isPresident
                              ? 'Présidence'
                              : isBureau
                              ? 'Bureau Exécutif'
                              : 'Conseil'}
                          </span>
                        </div>
                      </div>

                      {/* Nom et Titre */}
                      <h4 className="font-display text-base sm:text-lg font-bold text-[#0B3827] group-hover:text-emerald-700 transition-colors leading-snug">
                        {member.fullName}
                      </h4>
                      <p className="text-xs sm:text-sm font-semibold text-emerald-800 mt-1">
                        {member.role}
                      </p>

                      {/* Rôle secondaire / Biographe / Attribution */}
                      {member.biography && (
                        <p className="text-xs text-slate-600 leading-relaxed mt-2.5 font-normal">
                          {member.biography}
                        </p>
                      )}
                    </div>

                    {/* Pied de carte : Période et Statut */}
                    <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500">
                      <span className="font-medium text-slate-600">
                        {member.mandatePeriod || 'Mandat 2024 – Présent'}
                      </span>
                      <span className="inline-flex items-center gap-1 font-semibold text-emerald-700">
                        <span className="w-1.5 h-1.5 rounded-full bg-emerald-500" />
                        <span>En exercice</span>
                      </span>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>

          {/* Cartouche de certification statutaire */}
          <div className="w-full bg-slate-50 border border-slate-200 rounded-2xl p-5 sm:p-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-center sm:text-left shadow-2xs">
            <div className="flex items-center gap-3">
              <span className="material-symbols-outlined text-2xl text-emerald-700 shrink-0">
                verified_user
              </span>
              <p className="text-xs sm:text-sm text-slate-600 leading-relaxed">
                Composition officielle du <strong>Conseil d&apos;Administration</strong> certifiée
                conforme au procès-verbal de l&apos;Assemblée Générale du MIDH.
              </p>
            </div>
            <a
              href="/contact"
              className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#0B3827] text-white text-xs font-semibold hover:bg-emerald-800 transition-colors shrink-0 shadow-xs"
            >
              <span className="material-symbols-outlined text-[15px]">mail</span>
              <span>Contacter les instances</span>
            </a>
          </div>

        </div>
      ) : (
        /* VUE ANCIENNES ÉQUIPES & ARCHIVES HISTORIQUES (Sans photos) */
        <div className="flex flex-col gap-6 animate-in fade-in-50 duration-300">
          {formerTeam.length > 0 ? (
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
              {formerTeam.map((member) => (
                <div
                  key={member.id}
                  className="bg-white rounded-2xl p-6 border border-slate-200 hover:border-slate-300 shadow-xs flex flex-col justify-between"
                >
                  <div>
                    <div className="flex items-center justify-between gap-2 mb-3">
                      <div className="w-10 h-10 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center font-bold text-xs">
                        {getInitials(member.fullName)}
                      </div>
                      <span className="text-xs font-bold text-slate-600 px-2.5 py-1 rounded-full bg-slate-100">
                        {member.mandatePeriod || 'Mandat passé'}
                      </span>
                    </div>
                    <h4 className="font-display text-lg font-bold text-[#0B3827]">
                      {member.fullName}
                    </h4>
                    <p className="text-xs font-semibold text-emerald-800 mt-1">{member.role}</p>
                    {member.biography && (
                      <p className="text-xs text-slate-600 leading-relaxed mt-3">
                        {member.biography}
                      </p>
                    )}
                  </div>
                </div>
              ))}
            </div>
          ) : (
            <div className="bg-slate-50 border border-slate-200/80 rounded-3xl p-8 sm:p-12 text-center flex flex-col items-center gap-4 max-w-2xl mx-auto">
              <div className="w-16 h-16 rounded-2xl bg-emerald-100/70 text-[#0B3827] flex items-center justify-center">
                <span className="material-symbols-outlined text-3xl">history_edu</span>
              </div>
              <h3 className="font-bold text-xl text-[#0B3827]">
                Archives des mandats historiques (Depuis 2000)
              </h3>
              <p className="text-sm text-slate-600 leading-relaxed max-w-lg">
                Les fiches des anciens présidents, secrétaires généraux et membres des conseils
                d&apos;administration précédents ayant servi le MIDH depuis le 8 octobre 2000 sont
                en cours d&apos;archivage documentaire par le secrétariat.
              </p>
              <div className="pt-2 text-xs font-semibold text-emerald-800 bg-emerald-50 px-4 py-2 rounded-full border border-emerald-200/60">
                🏛️ Archives administrées depuis le back-office WordPress.
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

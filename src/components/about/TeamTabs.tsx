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

  // Classification pour l'organigramme actuel
  const president = currentTeam.find(
    (m) =>
      /pr[eé]sident/i.test(m.role) ||
      /pr[eé]sident/i.test(m.fullName) ||
      m.order === 1
  );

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
  });

  const boardMembers = currentTeam.filter((m) => {
    if (president && m.id === president.id) return false;
    if (executiveBureau.some((b) => b.id === m.id)) return false;
    return true;
  });

  // Fonction utilitaire pour générer des initiales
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

      {/* VUE ORGANIGRAMME OFFICIEL (Sans photos, structure hiérarchique épurée) */}
      {activeTab === 'actuel' ? (
        <div className="flex flex-col items-center gap-8 sm:gap-10 animate-in fade-in-50 duration-300">
          {/* NIVEAU 1 : PRÉSIDENCE DU CONSEIL D'ADMINISTRATION */}
          {president && (
            <div className="w-full max-w-xl">
              <div className="relative bg-gradient-to-br from-[#0B3827] to-[#0F7326] text-white p-6 sm:p-8 rounded-3xl shadow-lg border border-emerald-500/30 text-center overflow-hidden group hover:shadow-xl transition-all">
                {/* Décoration d'arrière-plan */}
                <div className="absolute -top-10 -right-10 w-36 h-36 bg-white/10 rounded-full blur-2xl pointer-events-none" />

                {/* Badge Sommet */}
                <div className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-white/15 backdrop-blur-md text-emerald-100 text-xs font-bold uppercase tracking-wider mb-4 border border-white/20">
                  <span className="material-symbols-outlined text-[15px] text-emerald-300">gavel</span>
                  <span>Instance Suprême de Décision</span>
                </div>

                {/* Avatar initiales stylisé */}
                <div className="w-16 h-16 rounded-2xl bg-white text-[#0B3827] mx-auto mb-4 flex items-center justify-center font-display font-black text-xl shadow-md border-2 border-emerald-300/40">
                  {getInitials(president.fullName)}
                </div>

                <h3 className="font-display text-2xl sm:text-3xl font-bold tracking-tight mb-1 text-white">
                  {president.fullName}
                </h3>
                <p className="text-emerald-100 text-sm sm:text-base font-semibold mb-3">
                  {president.role}
                </p>

                {president.biography && (
                  <p className="text-emerald-50/90 text-xs sm:text-sm leading-relaxed max-w-md mx-auto mb-4 font-normal">
                    {president.biography}
                  </p>
                )}

                <div className="pt-3 border-t border-white/15 flex items-center justify-center gap-3 text-xs text-emerald-200">
                  <span className="inline-flex items-center gap-1">
                    <span className="w-2 h-2 rounded-full bg-emerald-300 animate-pulse" />
                    <span>{president.mandatePeriod || 'Mandat 2024 – Présent'}</span>
                  </span>
                  <span>•</span>
                  <span>Abidjan, Côte d&apos;Ivoire</span>
                </div>
              </div>

              {/* Ligne de connexion hiérarchique vers le Bureau */}
              <div className="flex flex-col items-center">
                <div className="w-0.5 h-8 bg-emerald-800/40" />
                <div className="px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200/70 text-emerald-800 text-[11px] font-bold tracking-wider uppercase shadow-2xs">
                  Bureau Exécutif &amp; Coordination
                </div>
                <div className="w-0.5 h-6 bg-emerald-800/40" />
              </div>
            </div>
          )}

          {/* NIVEAU 2 : BUREAU EXÉCUTIF (Secrétariat & Trésorerie) */}
          {executiveBureau.length > 0 && (
            <div className="w-full">
              <div className="grid grid-cols-1 md:grid-cols-3 gap-5 sm:gap-6">
                {executiveBureau.map((member) => (
                  <div
                    key={member.id}
                    className="bg-white rounded-2xl sm:rounded-3xl p-6 border border-slate-200/90 hover:border-emerald-700/50 shadow-xs hover:shadow-md transition-all flex flex-col justify-between group"
                  >
                    <div>
                      <div className="flex items-center justify-between gap-3 mb-4">
                        <div className="w-12 h-12 rounded-xl bg-emerald-50 text-[#0B3827] flex items-center justify-center font-bold text-sm border border-emerald-100 group-hover:bg-[#0B3827] group-hover:text-white transition-colors">
                          {getInitials(member.fullName)}
                        </div>
                        <span className="text-[11px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200/60">
                          {member.mandatePeriod || '2024 – Présent'}
                        </span>
                      </div>

                      <h4 className="font-display text-lg sm:text-xl font-bold text-[#0B3827] group-hover:text-emerald-700 transition-colors">
                        {member.fullName}
                      </h4>
                      <p className="text-xs sm:text-sm font-semibold text-emerald-800 mt-1">
                        {member.role}
                      </p>

                      {member.biography && (
                        <p className="text-xs sm:text-sm text-slate-600 leading-relaxed mt-3 font-normal line-clamp-3">
                          {member.biography}
                        </p>
                      )}
                    </div>

                    {member.email && (
                      <div className="mt-4 pt-3 border-t border-slate-100">
                        <a
                          href={`mailto:${member.email}`}
                          className="inline-flex items-center gap-1.5 text-xs text-emerald-800 hover:text-emerald-950 font-medium truncate"
                        >
                          <span className="material-symbols-outlined text-[15px]">mail</span>
                          <span className="truncate">{member.email}</span>
                        </a>
                      </div>
                    )}
                  </div>
                ))}
              </div>

              {/* Ligne de connexion vers les Membres du CA */}
              <div className="flex flex-col items-center mt-6">
                <div className="w-0.5 h-8 bg-emerald-800/40" />
                <div className="px-3 py-1 rounded-full bg-slate-100 border border-slate-200 text-slate-700 text-[11px] font-bold tracking-wider uppercase shadow-2xs">
                  Membres du Conseil d&apos;Administration
                </div>
                <div className="w-0.5 h-6 bg-emerald-800/40" />
              </div>
            </div>
          )}

          {/* NIVEAU 3 : COLLÈGE DES MEMBRES DU CONSEIL D'ADMINISTRATION */}
          {boardMembers.length > 0 && (
            <div className="w-full">
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
                {boardMembers.map((member) => (
                  <div
                    key={member.id}
                    className="bg-white rounded-2xl p-5 border border-slate-200/80 hover:border-emerald-600/40 hover:shadow-sm transition-all flex flex-col justify-between group"
                  >
                    <div>
                      <div className="flex items-center justify-between gap-2 mb-3">
                        <div className="w-9 h-9 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center font-bold text-xs group-hover:bg-emerald-50 group-hover:text-emerald-900 transition-colors">
                          {getInitials(member.fullName)}
                        </div>
                        <span className="text-[10px] font-semibold text-slate-500 uppercase">
                          Conseil
                        </span>
                      </div>

                      <h5 className="font-bold text-sm sm:text-base text-[#0B3827] leading-snug group-hover:text-emerald-700 transition-colors">
                        {member.fullName}
                      </h5>
                      <p className="text-[11px] font-semibold text-emerald-800 mt-0.5">
                        {member.role || "Membre du Conseil d'Administration"}
                      </p>

                      {member.biography && (
                        <p className="text-xs text-slate-500 leading-relaxed mt-2 line-clamp-2">
                          {member.biography}
                        </p>
                      )}
                    </div>

                    <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                      <span>Statut</span>
                      <span className="text-emerald-700 font-medium">Actif</span>
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {/* Cartouche d'authentification statutaire */}
          <div className="w-full bg-slate-50 border border-slate-200 rounded-2xl p-5 sm:p-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-center sm:text-left">
            <div className="flex items-center gap-3">
              <span className="material-symbols-outlined text-2xl text-emerald-700 shrink-0">
                verified_user
              </span>
              <p className="text-xs sm:text-sm text-slate-600 leading-relaxed">
                Composition officielle du <strong>Conseil d&apos;Administration</strong> certifiée
                conforme aux statuts et au règlement intérieur du MIDH.
              </p>
            </div>
            <a
              href="/contact"
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#0B3827] text-white text-xs font-semibold hover:bg-emerald-800 transition-colors shrink-0 shadow-xs"
            >
              <span className="material-symbols-outlined text-[15px]">mail</span>
              <span>Écrire à la gouvernance</span>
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

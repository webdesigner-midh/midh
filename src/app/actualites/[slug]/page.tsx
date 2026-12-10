import type { Metadata } from 'next';
import { getArticleBySlug, getArticles } from '@/services/wordpress';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { sanitizeRichHtml } from '@/lib/sanitize';
import ArticleViewTracker from '@/components/articles/ArticleViewTracker';
import ArticleShareBar from '@/components/articles/ArticleShareBar';

export const revalidate = 30; // Revalidation ISR toutes les 30s
export const dynamicParams = true; // Permet aux nouveaux articles publiés d'être servis immédiatement

interface ArticlePageProps {
  params: Promise<{ slug: string }>;
}

/**
 * Nettoie le code HTML provenant de WordPress pour prévenir les injections XSS
 */
function sanitizeArticleHtml(html: string): string {
  if (!html) return '<p>Aucun contenu supplémentaire rédigé.</p>';
  return sanitizeRichHtml(html);
}

export async function generateMetadata({ params }: ArticlePageProps): Promise<Metadata> {
  const { slug } = await params;
  const article = await getArticleBySlug(slug);

  if (!article) {
    return {
      title: 'Article introuvable | MIDH',
    };
  }

  // Titre optimisé et concis pour les partages sociaux et le SEO
  const rawTitle = (article.title || '').trim();
  const shortTitle = rawTitle.length > 68 ? `${rawTitle.slice(0, 65).trim()}…` : rawTitle;
  const siteUrl = process.env.NEXT_PUBLIC_SITE_URL || 'https://midh-ci.org';
  const pageUrl = `${siteUrl.replace(/\/$/, '')}/actualites/${slug}`;

  // Image OpenGraph absolue obligatoire pour WhatsApp, Facebook, X et LinkedIn
  let ogImageUrl = article.featuredImage || `${siteUrl}/images/hero/hero-bg.jpg`;
  if (ogImageUrl.startsWith('/')) {
    ogImageUrl = `${siteUrl}${ogImageUrl}`;
  }

  return {
    title: `${shortTitle} | MIDH`,
    description: article.excerpt || 'Article et publication officielle du Mouvement Ivoirien des Droits Humains (MIDH).',
    openGraph: {
      title: shortTitle,
      description: article.excerpt || 'Découvrez cette publication officielle du MIDH.',
      url: pageUrl,
      siteName: 'MIDH — Mouvement Ivoirien des Droits Humains',
      type: 'article',
      publishedTime: article.date,
      images: [
        {
          url: ogImageUrl,
          width: 1200,
          height: 630,
          alt: shortTitle,
        },
      ],
    },
    twitter: {
      card: 'summary_large_image',
      title: shortTitle,
      description: article.excerpt || 'Publication officielle du MIDH.',
      images: [ogImageUrl],
      creator: '@midh_ci',
    },
  };
}

export async function generateStaticParams() {
  const articles = await getArticles();
  return articles.map((article) => ({
    slug: article.slug,
  }));
}

export default async function ArticleDetailPage({ params }: ArticlePageProps) {
  const { slug } = await params;
  const [article, allArticles] = await Promise.all([
    getArticleBySlug(slug),
    getArticles(),
  ]);

  if (!article) {
    notFound();
  }

  // Articles suggérés / connexes (excluant l'article courant)
  const relatedArticles = allArticles.filter((a) => a.id !== article.id).slice(0, 3);

  // Estimation du temps de lecture
  const wordCount = (article.content || '').replace(/<[^>]+>/g, '').split(/\s+/).length;
  const readTime = Math.max(1, Math.ceil(wordCount / 200));

  return (
    <div className="w-full bg-[#f6faf5] min-h-screen pt-20 sm:pt-24 pb-16 sm:pb-20">
      {/* 1. HERO INSTITUTIONNEL DE L'ARTICLE */}
      <section className="w-full bg-gradient-to-b from-surface-container-high/40 to-transparent border-b border-outline-variant/30 pt-6 sm:pt-8 pb-10 sm:pb-12">
        <div className="max-w-4xl mx-auto px-4 sm:px-6 md:px-8 flex flex-col gap-4 sm:gap-6">
          {/* Fil d'Ariane épuré */}
          <nav aria-label="Fil d'Ariane" className="flex items-center gap-2 font-caption text-caption text-secondary flex-wrap">
            <Link href="/" className="hover:text-primary transition-colors flex items-center gap-1">
              <span className="material-symbols-outlined text-[15px]">home</span>
              <span>Accueil</span>
            </Link>
            <span className="text-outline-variant">/</span>
            <Link href="/actualites" className="hover:text-primary transition-colors">
              Actualités &amp; Plaidoyers
            </Link>
            <span className="text-outline-variant">/</span>
            <span className="text-on-surface font-semibold truncate max-w-[200px] sm:max-w-md">
              {article.title}
            </span>
          </nav>

          {/* Badges & Métadonnées d'autorité */}
          <div className="flex items-center gap-2 sm:gap-3 flex-wrap text-caption font-semibold">
            <span className="px-3 py-1 rounded-full bg-primary text-white font-bold tracking-wide uppercase shadow-xs text-xs">
              {article.categoryLabel || 'Actualité'}
            </span>
            <span className="flex items-center gap-1 text-secondary bg-surface-container-high/60 px-2.5 py-1 rounded-full text-xs">
              <span className="material-symbols-outlined text-[14px]">calendar_today</span>
              {article.formattedDate}
            </span>
            <span className="flex items-center gap-1 text-secondary bg-surface-container-high/60 px-2.5 py-1 rounded-full text-xs">
              <span className="material-symbols-outlined text-[14px]">schedule</span>
              {readTime} min de lecture
            </span>
            <span className="flex items-center gap-1 text-secondary bg-surface-container-high/60 px-2.5 py-1 rounded-full text-xs">
              <span className="material-symbols-outlined text-[14px]">verified_user</span>
              {article.author || 'MIDH'}
            </span>
            <ArticleViewTracker articleId={article.id} initialViews={article.views || 0} />
          </div>

          {/* Grand Titre Éditorial */}
          <h1 className="font-display text-2xl sm:text-3xl md:text-4xl lg:text-5xl font-extrabold text-[#0B3827] leading-[1.18] tracking-tight break-words">
            {article.title}
          </h1>

          {/* Chapô / Excerpt si présent et non auto-tronqué */}
          {article.excerpt && !/\[\s*(?:\.\.\.|…)\s*\]\s*$/.test(article.excerpt.trim()) && (
            <p className="font-body-lg text-base sm:text-lg md:text-xl text-on-surface-variant leading-relaxed font-medium border-l-4 border-primary pl-4 sm:pl-5 bg-white/70 py-3 rounded-r-xl shadow-xs">
              {article.excerpt}
            </p>
          )}

          {/* Partage rapide en haut de page */}
          <div className="pt-2">
            <ArticleShareBar
              title={article.title}
              slug={article.slug}
              featuredImage={article.featuredImage}
              excerpt={article.excerpt}
              views={article.views}
              variant="compact"
            />
          </div>
        </div>
      </section>

      {/* 2. CONTENU PRINCIPAL + IMAGE MISE EN AVANT */}
      <main className="max-w-4xl mx-auto px-4 sm:px-6 md:px-8 mt-8 sm:mt-10">
        {/* Grande Image à la Une (cadre adaptatif non-coupé pour photos, affiches ou communiqués) */}
        {article.featuredImage ? (
          <div className="relative w-full rounded-2xl overflow-hidden shadow-lg border border-outline-variant/40 mb-8 sm:mb-10 bg-slate-100">
            <img
              src={article.featuredImage}
              alt=""
              aria-hidden="true"
              className="absolute inset-0 w-full h-full object-cover scale-110 blur-2xl opacity-25 pointer-events-none select-none"
            />
            <div className="relative z-10 w-full flex items-center justify-center p-3 sm:p-5">
              <img
                src={article.featuredImage}
                alt={article.title}
                className="w-auto max-w-full max-h-[340px] sm:max-h-[480px] object-contain rounded-xl shadow-sm"
              />
            </div>
          </div>
        ) : (
          <div className="w-full h-48 sm:h-64 rounded-2xl bg-gradient-to-br from-[#e8efe9] to-[#d6e4d7] flex flex-col items-center justify-center text-center p-6 mb-10 border border-outline-variant/30">
            <span className="material-symbols-outlined text-[48px] text-primary/60 mb-2">newspaper</span>
            <span className="font-label-md text-label-md uppercase tracking-wider font-bold text-[#0B3827]">
              Publication officielle MIDH
            </span>
            <span className="font-caption text-caption text-secondary mt-1">
              Mouvement Ivoirien des Droits Humains
            </span>
          </div>
        )}

        {/* Corps de l'article HTML rendu proprement et sécurisé */}
        <article
          className="article-body bg-white rounded-2xl p-5 sm:p-8 md:p-12 shadow-sm border border-outline-variant/40 text-[#181d1a] overflow-hidden"
          // nosemgrep: typescript.react.security.audit.react-dangerouslysetinnerhtml.react-dangerouslysetinnerhtml
          dangerouslySetInnerHTML={{ __html: sanitizeArticleHtml(article.content) }}
        />

        {/* 3. ENCADRÉ D'AUTORITÉ INSTITUTIONNELLE DU MIDH */}
        <div className="mt-12 bg-gradient-to-r from-[#004d15] to-[#006b1f] text-white p-8 rounded-2xl shadow-md flex flex-col sm:flex-row items-center justify-between gap-6">
          <div className="flex flex-col gap-2 text-center sm:text-left">
            <span className="font-label-md text-label-md uppercase tracking-wider text-[#bcead1] font-bold">
              À propos de cette publication
            </span>
            <h3 className="font-headline-sm text-xl font-bold">
              Une initiative du Mouvement Ivoirien des Droits Humains
            </h3>
            <p className="font-body-sm text-sm text-[#d8f5dc] max-w-xl leading-relaxed">
              Le MIDH agit au quotidien pour l&apos;assistance juridique aux victimes, la défense de l&apos;état de droit et l&apos;éducation civique en Côte d&apos;Ivoire.
            </p>
          </div>
          <Link
            href="/contact"
            className="inline-flex items-center gap-2 bg-white text-[#006b1f] hover:bg-[#bcead1] font-label-lg font-bold px-6 py-3 rounded-xl transition-all shadow-sm shrink-0 active:scale-95"
          >
            <span className="material-symbols-outlined text-[18px]">mail</span>
            <span>Contacter le MIDH</span>
          </Link>
        </div>

        {/* 4. ACTIONS DE PARTAGE AVEC APERÇU VISUEL & NAVIGATION RETOUR */}
        <section aria-label="Partager cette publication" className="mt-10">
          <ArticleShareBar
            title={article.title}
            slug={article.slug}
            featuredImage={article.featuredImage}
            excerpt={article.excerpt}
            views={article.views}
            variant="full"
          />

          <div className="flex items-center justify-between pt-4 border-t border-outline-variant/30">
            <Link
              href="/actualites"
              className="inline-flex items-center gap-2 text-primary hover:text-[#0F7326] font-label-lg font-bold transition-all group"
            >
              <span className="material-symbols-outlined text-[20px] transition-transform group-hover:-translate-x-1">arrow_back</span>
              <span>Retour à toutes les actualités</span>
            </Link>

            <span className="text-caption text-secondary font-medium hidden sm:inline-block">
              MIDH &copy; Défense et promotion des droits humains
            </span>
          </div>
        </section>

        {/* 5. AUTRES PUBLICATIONS RECOMMANDÉES */}
        {relatedArticles.length > 0 && (
          <section className="mt-16">
            <div className="flex items-center justify-between mb-8">
              <h2 className="font-headline-sm text-2xl font-bold text-[#0B3827]">
                À lire également
              </h2>
              <Link href="/actualites" className="text-primary hover:underline font-label-md text-sm font-semibold">
                Voir tout &rarr;
              </Link>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
              {relatedArticles.map((item) => (
                <Link
                  key={item.id}
                  href={`/actualites/${item.slug}`}
                  className="bg-white rounded-xl overflow-hidden border border-outline-variant/40 shadow-xs hover:shadow-md transition-all flex flex-col justify-between group"
                >
                  <div className="h-40 bg-surface-container relative overflow-hidden">
                    {item.featuredImage ? (
                      <img
                        src={item.featuredImage}
                        alt={item.title}
                        className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                      />
                    ) : (
                      <div className="w-full h-full flex items-center justify-center text-primary/40">
                        <span className="material-symbols-outlined text-[36px]">article</span>
                      </div>
                    )}
                    <span className="absolute top-2.5 left-2.5 bg-black/70 backdrop-blur-sm text-white px-2 py-0.5 rounded text-[11px] font-semibold">
                      {item.categoryLabel}
                    </span>
                  </div>
                  <div className="p-4 flex flex-col justify-between flex-grow gap-3">
                    <span className="text-[12px] text-secondary font-medium">{item.formattedDate}</span>
                    <h3 className="font-title-md font-bold text-[#0B3827] group-hover:text-primary transition-colors line-clamp-2">
                      {item.title}
                    </h3>
                    <p className="font-body-xs text-xs text-on-surface-variant line-clamp-2 leading-relaxed">
                      {item.excerpt}
                    </p>
                    <span className="inline-flex items-center gap-1 text-primary text-xs font-bold pt-2 border-t border-surface-container">
                      Lire &rarr;
                    </span>
                  </div>
                </Link>
              ))}
            </div>
          </section>
        )}
      </main>
    </div>
  );
}

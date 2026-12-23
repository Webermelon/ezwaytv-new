import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Star } from 'lucide-react'

import { ApiError } from '@/lib/api'
import { isNativeIosApp } from '@/lib/native-platform'
import type { MediaItem } from '@/modules/home/types'
import { loadChannelRating, removeChannelRating, saveChannelRating, type ChannelRatingSummary } from './ondemandApi'

/** Channel ratings are temporarily hidden. Set to true and rebuild to show them again. */
export const SHOW_CHANNEL_RATINGS: boolean = false

const STARS = [1, 2, 3, 4, 5]
const LABELS = ['', 'Poor', 'Fair', 'Good', 'Great', 'Excellent']

function redirectToLogin() {
  window.location.href = `/login?redirect=${encodeURIComponent(window.location.pathname + window.location.search)}`
}

/** Read-only "★ 4.6 (128)" chip, used on channel cards and the profile header. */
export function ChannelRatingChip({
  average,
  count,
  className = '',
}: {
  average?: number | null
  count?: number | null
  className?: string
}) {
  const total = Number(count ?? 0)
  if (!SHOW_CHANNEL_RATINGS || !total || average === null || average === undefined) return null

  return (
    <span
      className={['inline-flex items-center gap-1', className].join(' ')}
      title={`${Number(average).toFixed(1)} out of 5 from ${total.toLocaleString()} ${total === 1 ? 'rating' : 'ratings'}`}
    >
      <Star className="h-3.5 w-3.5 fill-[#edc342] text-[#edc342]" />
      {Number(average).toFixed(1)}
      <span className="font-semibold opacity-70">({formatCount(total)})</span>
    </span>
  )
}

type RatingVariant = 'panel' | 'inline'

/** Interactive 1–5 star rating for a channel profile. */
export function ChannelRatingPanel({ profile }: { profile: MediaItem }) {
  return <ChannelRating username={profile.username ?? ''} initial={profile.rating} variant="panel" />
}

/**
 * Channel rating widget.
 * - panel:  full block used on the channel page
 * - inline: compact row used next to the channel name on the video player page
 */
export function ChannelRating({
  username,
  initial,
  variant = 'panel',
  className = '',
}: {
  username: string
  initial?: MediaItem['rating']
  variant?: RatingVariant
  className?: string
}) {
  const queryClient = useQueryClient()
  const queryKey = ['ondemand-rating', username]
  const [hovered, setHovered] = useState<number | null>(null)
  const [message, setMessage] = useState('')

  const ratingQuery = useQuery({
    queryKey,
    queryFn: () => loadChannelRating(username),
    enabled: SHOW_CHANNEL_RATINGS && Boolean(username),
    staleTime: 30_000,
  })

  const fallback: ChannelRatingSummary = {
    average: initial?.average ?? null,
    count: Number(initial?.count ?? 0),
    user_rating: null,
    can_rate: Boolean(window.isAuthenticated),
    is_owner: false,
  }
  const summary = ratingQuery.data ?? fallback

  const mutation = useMutation({
    mutationFn: (value: number | null) => (value === null ? removeChannelRating(username) : saveChannelRating(username, value)),
    onMutate: (value) => {
      const previous = queryClient.getQueryData<ChannelRatingSummary | null>(queryKey)
      queryClient.setQueryData<ChannelRatingSummary>(queryKey, { ...summary, user_rating: value })
      return { previous }
    },
    onSuccess: (data, value) => {
      if (data) queryClient.setQueryData(queryKey, data)
      setMessage(value === null ? 'Rating removed' : 'Thanks for rating!')
      window.setTimeout(() => setMessage(''), 2200)
    },
    onError: (error, _value, context) => {
      queryClient.setQueryData(queryKey, context?.previous ?? null)
      if (error instanceof ApiError && error.status === 401) {
        redirectToLogin()
        return
      }
      setMessage(error instanceof Error ? error.message : 'Rating could not be saved.')
      window.setTimeout(() => setMessage(''), 3000)
    },
  })

  if (!SHOW_CHANNEL_RATINGS || !username) return null

  const canInteract = !summary.is_owner && !(isNativeIosApp() && !window.isAuthenticated)
  const current = summary.user_rating ?? 0
  const display = hovered ?? current
  const hasRatings = summary.count > 0 && summary.average !== null
  const inline = variant === 'inline'
  const starSize = inline ? 'h-5 w-5' : 'h-6 w-6'

  function choose(value: number) {
    if (!window.isAuthenticated) {
      redirectToLogin()
      return
    }
    if (mutation.isPending) return
    mutation.mutate(value === current ? null : value)
  }

  const picker = canInteract ? (
    <div className={['flex flex-wrap items-center', inline ? 'gap-2' : 'gap-3 border-white/10 sm:border-l sm:pl-5'].join(' ')}>
      <span className={inline ? 'text-[11px] font-bold uppercase tracking-wide text-white/52' : 'text-xs font-bold uppercase tracking-wide text-white/62'}>
        {current ? 'Your rating' : inline ? 'Rate channel' : 'Rate this channel'}
      </span>
      <div className="flex items-center" role="radiogroup" aria-label="Rate this channel" onMouseLeave={() => setHovered(null)}>
        {STARS.map((value) => (
          <button
            key={value}
            type="button"
            role="radio"
            aria-checked={current === value}
            aria-label={`${value} ${value === 1 ? 'star' : 'stars'} – ${LABELS[value]}`}
            title={value === current ? 'Click again to remove your rating' : LABELS[value]}
            disabled={mutation.isPending}
            onMouseEnter={() => setHovered(value)}
            onFocus={() => setHovered(value)}
            onBlur={() => setHovered(null)}
            onClick={() => choose(value)}
            className="rounded p-0.5 transition hover:scale-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:cursor-wait"
          >
            <Star
              className={[
                starSize,
                'transition-colors',
                value <= display ? 'fill-[#edc342] text-[#edc342]' : 'text-white/30',
              ].join(' ')}
            />
          </button>
        ))}
      </div>
      <span className="min-w-14 text-xs font-semibold text-white/62" aria-live="polite">
        {mutation.isPending ? <Loader2 className="h-4 w-4 animate-spin" /> : message || (display ? LABELS[display] : '')}
      </span>
    </div>
  ) : null

  if (inline) {
    const countLabel = hasRatings
      ? `${summary.count.toLocaleString()} ${summary.count === 1 ? 'rating' : 'ratings'}`
      : 'No ratings yet'
    const status = mutation.isPending
      ? 'Saving…'
      : message || (hovered ? LABELS[hovered] : current ? `You rated: ${LABELS[current]}` : 'Tap a star to rate')

    // Phones: one balanced row in a card — score + status on the left, stars on the right.
    // sm and up: a compact row next to the channel name.
    return (
      <div
        aria-label="Channel rating"
        className={[
          'flex w-full items-center justify-between gap-3 rounded-md border border-white/10 bg-white/[0.04] px-3.5 py-2.5',
          'sm:w-auto sm:justify-start sm:gap-x-4 sm:rounded-none sm:border-y-0 sm:border-r-0 sm:bg-transparent sm:py-0 sm:pr-0',
          className,
        ].join(' ')}
      >
        <div className="min-w-0" title={hasRatings ? `${Number(summary.average).toFixed(1)} out of 5` : undefined}>
          <p className="flex items-baseline gap-1.5 whitespace-nowrap">
            <Star className="h-4 w-4 shrink-0 self-center fill-[#edc342] text-[#edc342]" />
            <span className="text-base font-black text-white sm:text-sm">{hasRatings ? Number(summary.average).toFixed(1) : '–'}</span>
            <span className="text-xs font-semibold text-white/46">{hasRatings ? `· ${countLabel}` : countLabel}</span>
          </p>
          {canInteract ? (
            <p className="mt-0.5 truncate text-[11px] font-semibold text-white/52 sm:hidden" aria-live="polite">
              {status}
            </p>
          ) : null}
        </div>

        {canInteract ? (
          <div className="flex shrink-0 items-center sm:gap-2">
            <span className="hidden text-[11px] font-bold uppercase tracking-wide text-white/52 sm:inline">
              {current ? 'Your rating' : 'Rate channel'}
            </span>
            <div className="-mr-1 flex items-center sm:mr-0" role="radiogroup" aria-label="Rate this channel" onMouseLeave={() => setHovered(null)}>
              {STARS.map((value) => (
                <button
                  key={value}
                  type="button"
                  role="radio"
                  aria-checked={current === value}
                  aria-label={`${value} ${value === 1 ? 'star' : 'stars'} – ${LABELS[value]}`}
                  title={value === current ? 'Click again to remove your rating' : LABELS[value]}
                  disabled={mutation.isPending}
                  onMouseEnter={() => setHovered(value)}
                  onFocus={() => setHovered(value)}
                  onBlur={() => setHovered(null)}
                  onClick={() => choose(value)}
                  className="rounded p-1 transition hover:scale-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:cursor-wait sm:p-0.5"
                >
                  <Star
                    className={[
                      'h-6 w-6 transition-colors sm:h-5 sm:w-5',
                      value <= display ? 'fill-[#edc342] text-[#edc342]' : 'text-white/30',
                    ].join(' ')}
                  />
                </button>
              ))}
            </div>
            <span className="hidden min-w-14 text-xs font-semibold text-white/62 sm:inline" aria-live="polite">
              {mutation.isPending ? <Loader2 className="h-4 w-4 animate-spin" /> : message || (display ? LABELS[display] : '')}
            </span>
          </div>
        ) : null}
      </div>
    )
  }

  return (
    <section
      aria-label="Channel rating"
      className={['mt-4 flex flex-wrap items-center gap-x-5 gap-y-3 rounded-md border border-white/10 bg-black/24 px-4 py-3', className].join(' ')}
    >
      <div className="flex items-center gap-3">
        <span className="text-3xl font-black leading-none text-white">
          {hasRatings ? Number(summary.average).toFixed(1) : '–'}
        </span>
        <div className="leading-tight">
          <StaticStars value={summary.average ?? 0} />
          <p className="mt-1 text-xs font-semibold text-white/52">
            {hasRatings
              ? `${summary.count.toLocaleString()} ${summary.count === 1 ? 'rating' : 'ratings'}`
              : 'No ratings yet'}
          </p>
        </div>
      </div>

      {picker ?? (summary.is_owner ? (
        <p className="text-xs font-semibold text-white/52 sm:border-l sm:border-white/10 sm:pl-5">
          Viewers can rate your channel from 1 to 5 stars.
        </p>
      ) : null)}
    </section>
  )
}

function StaticStars({ value }: { value: number }) {
  return (
    <span className="flex items-center gap-0.5" aria-hidden="true">
      {STARS.map((star) => {
        const fill = Math.max(0, Math.min(1, value - (star - 1)))
        return (
          <span key={star} className="relative inline-block h-4 w-4">
            <Star className="absolute inset-0 h-4 w-4 text-white/25" />
            <span className="absolute inset-0 overflow-hidden" style={{ width: `${fill * 100}%` }}>
              <Star className="h-4 w-4 fill-[#edc342] text-[#edc342]" />
            </span>
          </span>
        )
      })}
    </span>
  )
}

function formatCount(count: number) {
  if (count < 1000) return count.toLocaleString()
  if (count < 1_000_000) return `${(count / 1000).toFixed(count < 10_000 ? 1 : 0).replace(/\.0$/, '')}k`
  return `${(count / 1_000_000).toFixed(1).replace(/\.0$/, '')}m`
}

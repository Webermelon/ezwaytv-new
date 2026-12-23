export type ApiEnvelope<T> = {
  status: boolean
  data?: T
  message?: string
  hasMore?: boolean
}

export type MediaItem = {
  id: number | string
  name: string
  slug?: string
  type?: string
  designation?: string | null
  poster_image?: string
  poster_tv_image?: string
  poster_url?: string
  hero_background_url?: string | null
  thumbnail_url?: string
  language_image?: string
  cover_image_url?: string
  avatar_image_url?: string
  profile_image?: string
  duration?: string | null
  channel_number?: number | string | null
  dashboard_order?: number | null
  access?: string
  movie_access?: string
  has_content_access?: number | boolean | null
  is_premium?: number | boolean | null
  show_premium_badge?: number | boolean | null
  plan_id?: number | string | null
  plan_level?: number | string | null
  required_plan_level?: number | string | null
  required_plan_name?: string | null
  current_plan_level?: number | string | null
  username?: string
  channel_name?: string | null
  channel_username?: string | null
  profile_url?: string
  ondemand_channel_id?: number | string | null
  videos_count?: number
  video_count?: number
  total_videos?: number
  movies_count?: number
  content_count?: number
  movies_enabled?: boolean
  playlists?: Array<{
    id: number | string
    name: string
    description?: string | null
    video_count?: number
    videos?: MediaItem[]
  }>
  movies?: MediaItem[]
  is_active?: boolean
  is_watch_list?: number | boolean | string | null
  is_in_watchlist?: number | boolean | string | null
  video_url?: string
  video_url_input?: string | null
  video_type?: string
  video_upload_type?: string | null
  trailer_url?: string | null
  trailer_url_type?: string | null
  bunny_video_url?: string | null
  episode_number?: number | string | null
  release_date?: string | null
  imdb_rating?: string | number | null
  language?: string | null
  casts?: Array<{ id?: number | string; name?: string | null }>
  directors?: Array<{ id?: number | string; name?: string | null }>
  genres?: Array<{ id?: number | string; name?: string | null }>
  description?: string | null
  short_desc?: string | null
  now_playing?: ProgramInfo | null
  next_playing?: ProgramInfo | null
  schedules_url?: string | null
  schedule_enabled?: boolean | number | null
  full_schedule?: ScheduleProgram[]
  suggested_content?: MediaItem[]
  video_qualities?: Array<{
    url_type?: string | null
    url?: string | null
  }>
  subtitle_info?: Array<{
    id?: number | string
    language?: string | null
    language_code?: string | null
    subtitle_file?: string | null
    is_default?: boolean | number | string | null
  }> | null
  rating?: {
    average?: number | null
    count?: number | null
  } | null
  stats?: {
    real_views?: number | null
    boost_views?: number | null
    display_views?: number | null
    total_views?: number | null
    show_views_frontend?: boolean | null
  } | null
  details?: {
    name?: string
    slug?: string
    type?: string
    access?: string
    category?: string
    description?: string | null
    thumbnail_image?: string | null
    server_url?: string | null
    vod_channel?: {
      id?: number | string
      name?: string | null
      username?: string | null
      url?: string | null
      button_name?: string | null
    } | null
    is_device_supported?: number | boolean | null
    has_content_access?: number | boolean | null
    required_plan_level?: number | string | null
    required_plan_name?: string | null
  }
}

export type ProgramInfo = {
  title?: string | null
  start_time?: string | null
  end_time?: string | null
  timezone?: string | null
  status?: string | null
  duration_seconds?: number | null
  elapsed_seconds?: number | null
}

export type ScheduleProgram = ProgramInfo & {
  id?: number | string
  start_at?: string | null
  end_at?: string | null
  meta?: Record<string, unknown> | null
}

export type DashboardData = {
  hero_background_url?: string | null
  homepage_rail_item_limit?: number | string | null
  continue_watch?: MediaItem[]
  top_10?: NamedRail
  latest_movie?: NamedRail
  popular_language?: NamedRail
  popular_movie?: NamedRail
  popular_tvshow?: NamedRail
  popular_video?: NamedRail
  hero_banner_slider_livetv?: NamedRail
  free_movie?: NamedRail
  personality?: NamedRail
  popular_personality?: NamedRail
  pay_per_view?: MediaItem[]
  custom_ads?: CustomPromo[]
  dynamic_data?: Record<string, NamedRail & { type?: string | null }>
}

export type NamedRail = {
  name: string
  data?: MediaItem[]
}

export type CustomPromo = {
  id?: number | string
  type?: 'image' | 'video' | string | null
  url?: string | null
  mobile_url?: string | null
  media?: string | null
  mobile_media?: string | null
  redirect_url?: string | null
  redirect_target?: 'new_tab' | 'same_tab' | string | null
  media_version?: number | string | null
  name?: string | null
}

export type LiveTvDashboard = {
  slider?: MediaItem[]
  channel_data?: MediaItem[]
  category_data?: Array<{
    id: number | string
    name: string
    channel_data?: MediaItem[]
  }>
}

export type PaginatedData<T> = {
  data?: T[]
  current_page?: number
  last_page?: number
  total?: number
}

export type AppConfiguration = {
  homepage_rail_item_limit?: number | string | null
}

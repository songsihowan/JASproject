<?php
/**
 * index.php — 로그인 첫 화면 (새 디자인 적용)
 *
 * 디자인: 글래스모피즘 + Tailwind. 소셜 로그인 4종 + 이메일 폼.
 * 동작: 네이버 버튼만 실제 OAuth 연결(naver_auth.php). 나머지는 아직 미구현 → "준비 중" 안내.
 * 왜: 디자인은 완성형이지만 백엔드는 네이버만 됨. 안 되는 버튼은 깨진 척하지 않고 안내만.
 */
require_once __DIR__ . '/config.php';

// 이미 로그인했으면 대시보드로.
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html class="light" lang="ko"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>로그인 | SNS Auto</title>
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&amp;family=Inter:wght@400;500;600&amp;family=JetBrains+Mono:wght@500&amp;family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<script id="tailwind-config">
      tailwind.config = {
        darkMode: "class",
        theme: { extend: {
            "colors": {
                    "secondary": "#006c49", "on-background": "#191b24", "on-surface-variant": "#424656",
                    "meta-blue": "#0668E1", "outline-variant": "#c2c6d8", "background": "#faf8ff",
                    "error": "#ba1a1a", "naver-green": "#03C75A", "kakao-yellow": "#FEE500",
                    "on-primary": "#ffffff", "surface-container": "#ecedfa", "surface-container-high": "#e6e7f4",
                    "primary-container": "#0066ff", "primary-fixed-dim": "#b3c5ff", "on-surface": "#191b24",
                    "outline": "#727687", "primary": "#0050cb", "surface-container-lowest": "#ffffff"
            },
            "borderRadius": { "DEFAULT": "0.25rem", "lg": "0.5rem", "xl": "0.75rem", "full": "9999px" },
            "spacing": { "gutter": "24px" },
            "fontFamily": {
                    "label-caps": ["JetBrains Mono"], "body-md": ["Inter"], "headline-lg": ["Plus Jakarta Sans"],
                    "body-lg": ["Inter"], "headline-md": ["Plus Jakarta Sans"]
            },
            "fontSize": {
                    "label-caps": ["12px", {"lineHeight": "16px", "letterSpacing": "0.05em", "fontWeight": "500"}],
                    "body-md": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                    "headline-lg": ["32px", {"lineHeight": "40px", "fontWeight": "700"}],
                    "body-lg": ["16px", {"lineHeight": "24px", "fontWeight": "400"}],
                    "headline-md": ["20px", {"lineHeight": "28px", "fontWeight": "600"}]
            }
          } },
      }
    </script>
<style>
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .glass-dark { background: rgba(25, 27, 36, 0.75); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.1); }
        .bg-gradient-deep { background: radial-gradient(circle at top right, #0050cb, #001849); min-height: 100vh; }
        .floating-circles { position: absolute; width: 100%; height: 100%; overflow: hidden; z-index: 0; }
        .circle { position: absolute; border-radius: 50%; background: rgba(0, 102, 255, 0.1); filter: blur(60px); animation: float 20s infinite ease-in-out; }
        @keyframes float { 0%, 100% { transform: translate(0, 0); } 50% { transform: translate(30px, -50px); } }
    </style>
</head>
<body class="bg-gradient-deep flex flex-col items-center justify-center p-gutter relative overflow-hidden">
<div class="floating-circles">
<div class="circle w-[500px] h-[500px] -top-24 -left-24"></div>
<div class="circle w-[400px] h-[400px] bottom-10 right-10" style="animation-delay: -5s; background: rgba(0, 80, 203, 0.15);"></div>
</div>

<main class="w-full max-w-[440px] z-10 flex flex-col items-center gap-8">
<div class="flex flex-col items-center gap-2">
<div class="w-20 h-20 rounded-xl shadow-2xl bg-primary-container flex items-center justify-center">
<span class="material-symbols-outlined text-white text-[40px]">rocket_launch</span>
</div>
<h1 class="font-headline-lg text-headline-lg text-surface-container-lowest tracking-tight">SNS Auto</h1>
</div>

<div class="glass-dark w-full p-8 md:p-10 rounded-xl shadow-2xl">
<div class="text-center mb-8">
<h2 class="font-headline-md text-headline-md text-surface-container-lowest mb-2">다시 오신 걸 환영해요</h2>
<p class="font-body-md text-body-md text-outline-variant">SNS 발행을 손쉽게 자동화하세요.</p>
</div>

<form class="space-y-4 mb-8" onsubmit="event.preventDefault(); notReady('이메일 로그인');">
<div class="space-y-1.5">
<label class="font-label-caps text-label-caps text-surface-container-lowest block px-1">이메일</label>
<div class="relative">
<span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[20px]">mail</span>
<input class="w-full h-12 bg-on-background/50 border-outline/30 rounded-lg pl-10 pr-4 text-surface-container-lowest placeholder:text-outline focus:border-primary-container focus:ring-1 focus:ring-primary-container transition-all outline-none font-body-md text-body-md" placeholder="name@company.com" type="email"/>
</div>
</div>
<div class="space-y-1.5">
<div class="flex justify-between items-center px-1">
<label class="font-label-caps text-label-caps text-surface-container-lowest block">비밀번호</label>
<a class="font-label-caps text-label-caps text-primary-fixed-dim hover:text-primary-container transition-colors" href="#">잊으셨나요?</a>
</div>
<div class="relative">
<span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[20px]">lock</span>
<input class="w-full h-12 bg-on-background/50 border-outline/30 rounded-lg pl-10 pr-4 text-surface-container-lowest placeholder:text-outline focus:border-primary-container focus:ring-1 focus:ring-primary-container transition-all outline-none font-body-md text-body-md" placeholder="••••••••" type="password"/>
</div>
</div>
<button type="submit" class="w-full h-12 bg-primary-container hover:bg-primary transition-colors text-on-primary font-headline-md text-body-lg rounded-lg shadow-lg flex items-center justify-center gap-2 group mt-6">
                    로그인
                    <span class="material-symbols-outlined text-[20px] group-hover:translate-x-1 transition-transform">arrow_forward</span>
</button>
</form>

<div class="flex items-center gap-4 mb-8">
<div class="h-[1px] flex-1 bg-outline/20"></div>
<span class="font-label-caps text-label-caps text-outline">또는 소셜 계정으로</span>
<div class="h-[1px] flex-1 bg-outline/20"></div>
</div>

<div class="grid grid-cols-2 gap-3">
<!-- Naver — 실제 작동 -->
<button onclick="location.href='naver_auth.php'" class="flex items-center justify-center gap-2 h-11 bg-naver-green hover:opacity-90 transition-opacity rounded-lg text-white font-body-md text-body-md">
<span class="font-bold text-lg">N</span> 네이버
</button>
<!-- Google -->
<button onclick="notReady('구글 로그인')" class="flex items-center justify-center gap-2 h-11 bg-white hover:bg-surface-container transition-colors rounded-lg text-on-background font-body-md text-body-md">
<svg class="w-4 h-4" viewbox="0 0 24 24">
<path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"></path>
<path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"></path>
<path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z" fill="#FBBC05"></path>
<path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"></path>
</svg> 구글
</button>
<!-- Kakao -->
<button onclick="notReady('카카오 로그인')" class="flex items-center justify-center gap-2 h-11 bg-kakao-yellow hover:opacity-90 transition-opacity rounded-lg text-[#3C1E1E] font-body-md text-body-md">
<span class="material-symbols-outlined text-[20px]" style="font-variation-settings: 'FILL' 1;">chat_bubble</span> 카카오
</button>
<!-- Facebook -->
<button onclick="notReady('페이스북 로그인')" class="flex items-center justify-center gap-2 h-11 bg-meta-blue hover:opacity-90 transition-opacity rounded-lg text-white font-body-md text-body-md">
<svg class="w-5 h-5 fill-current" viewbox="0 0 24 24">
<path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"></path>
</svg> 페이스북
</button>
</div>
</div>

<p class="font-body-md text-body-md text-outline-variant">
            계정이 없으신가요?
            <a onclick="notReady('회원가입')" class="text-primary-fixed-dim hover:text-primary-container font-semibold transition-colors cursor-pointer">무료로 시작하기</a>
</p>
</main>

<script>
        // 아직 안 만든 기능은 안내만 (지금은 네이버 로그인만 작동).
        function notReady(name){
            alert((name||'이 기능') + '은 준비 중이에요. 지금은 네이버 로그인만 가능합니다 🙏');
        }
        // 카드 마우스 패럴랙스
        document.addEventListener('mousemove', (e) => {
            const card = document.querySelector('.glass-dark');
            if (!card) return;
            const xAxis = (window.innerWidth / 2 - e.pageX) / 50;
            const yAxis = (window.innerHeight / 2 - e.pageY) / 50;
            card.style.transform = `rotateY(${xAxis}deg) rotateX(${yAxis}deg)`;
        });
        document.querySelectorAll('input').forEach(input => {
            input.addEventListener('focus', () => { input.parentElement.querySelector('.material-symbols-outlined')?.classList.add('text-primary-container'); });
            input.addEventListener('blur', () => { input.parentElement.querySelector('.material-symbols-outlined')?.classList.remove('text-primary-container'); });
        });
    </script>
</body></html>

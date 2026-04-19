# 🧪 MOCK CENTER UI/UX UPDATE - TESTING GUIDE

## 👋 QUICK START

The Mock Center page has been completely redesigned with a clean, premium UI. Changes are live on both web and mobile platforms.

### Current Status
- ✅ **Servers Running:**
  - Vite Dev Server: http://localhost:5173/ (or proxied via Laravel)
  - Laravel API Server: http://localhost:8000/
  - App URL: http://localhost:8000/app/mock

---

## 🌐 TESTING ON WEB (Desktop, Tablet, Mobile Browser)

### Desktop Testing (1920x1080+)

1. **Open the app:**
   ```
   http://localhost:8000/app
   ```

2. **Navigate to Mock Center:**
   - Click "Mocks" tab in bottom navigation
   - Or click "Mock Test" card on home page
   - URL should be: `http://localhost:8000/app/mock`

3. **Visual Checklist:**
   - [ ] Page title "Mock Center" visible (large, bold, white)
   - [ ] Subtitle "Select your test and start practicing!" visible
   - [ ] Search bar is full-width with search icon on right
   - [ ] Live Test hero card shows with orange gradient background
   - [ ] Hero card has white "Register Now" button
   - [ ] Mock types grid shows 2x2 layout (Full Mock, Subject, Topic, PYQ)
   - [ ] Each mock type has an icon and description
   - [ ] Previous Attempts section shows last mock with score & trend
   - [ ] Available mocks list below shows all mocks
   - [ ] Bottom navigation shows 4 tabs (Home, Mentor, Mocks ✓, Profile)

4. **Interaction Testing:**
   - [ ] Type in search bar → mocks filter in real-time
   - [ ] Hover over mock cards → subtle transparency/border change
   - [ ] Click "Register Now" → navigates or shows modal (design check)
   - [ ] Click mock type cards → visual feedback (no crash)
   - [ ] Click available mock → starts mock flow (if data loaded)
   - [ ] Scroll → smooth, no jank

### Tablet Testing (768px width)

1. **Use DevTools to simulate tablet:**
   - Open DevTools (F12)
   - Click device toolbar icon
   - Select "iPad" or set width to 768px

2. **Visual Checklist:**
   - [ ] All elements visible without horizontal scroll
   - [ ] Mock grid still 2 columns (not 1)
   - [ ] Search bar responsive and usable
   - [ ] Hero card looks good at this width
   - [ ] Cards have proper spacing
   - [ ] Text is readable (no overflow)

### Mobile Testing (360px width)

1. **Mobile viewport simulation:**
   - DevTools → Select "iPhone SE" or set width to 360px
   - Check "Responsive" box

2. **Visual Checklist:**
   - [ ] Page title visible and readable
   - [ ] Search bar doesn't overflow
   - [ ] Search icon positioned correctly
   - [ ] Hero card takes full width with padding
   - [ ] "Register Now" button full width
   - [ ] Mock grid 2 columns (cards roughly 50% width each)
   - [ ] Previous attempts card fits horizontally
   - [ ] Mock list items don't overflow
   - [ ] Bottom navigation shows all 4 tabs
   - [ ] No horizontal scroll anywhere
   - [ ] Tap targets are >44px (touch-friendly)

3. **Mobile Interaction:**
   - [ ] Search bar can be tapped and typed in
   - [ ] Keyboard appears without covering search bar
   - [ ] Mock cards are clickable (visual feedback)
   - [ ] Scrolling is smooth
   - [ ] No console errors (F12 → Console tab)

### Responsive Test Across All Widths

1. **DevTools → Responsive Design Mode**
   - View port size: Toggle between different widths
   - Test at: 360px, 480px, 768px, 1024px, 1440px, 1920px

2. **Key breakpoints to test:**
   - [ ] 360px - Mobile minimum
   - [ ] 420px - Mobile maximum (specs say optimize for this)
   - [ ] 480px - Larger phone
   - [ ] 768px - Tablet
   - [ ] 1920px - Desktop

---

## 📱 TESTING ON MOBILE APP (React Native)

### Setup

1. **Start the mobile app (if using Expo):**
   ```bash
   cd mobile-app
   npm start
   # or
   expo start
   ```

2. **Run on device or emulator:**
   - iOS: Press `i` in terminal
   - Android: Press `a` in terminal
   - Or scan QR code with Expo Go app

### Testing Checklist

1. **Initial Load:**
   - [ ] App loads without crashing
   - [ ] Can log in (use demo account: premium@vertexexam.ai / password)
   - [ ] Bootstrap data loads (no "Loading..." indefinitely)

2. **Navigate to Mock Center:**
   - [ ] Tab navigation shows "Mock" tab
   - [ ] Tap "Mock" tab → navigates to mock screen
   - [ ] Page title "Mock Center" appears
   - [ ] All elements render (no blank screen)

3. **Search Bar:**
   - [ ] Tap search bar → keyboard appears
   - [ ] Can type in search bar
   - [ ] Mock list filters as you type
   - [ ] Filtered results show "Search Results" header
   - [ ] Clear search → shows all mocks again

4. **Live Test Hero Card:**
   - [ ] Card shows orange background (#f97316)
   - [ ] "Live Test" text visible in white
   - [ ] "LIVE SOON" pill badge visible
   - [ ] Date/time text readable
   - [ ] Meta text "12,000+ students..." visible
   - [ ] "Register Now" button full width and tappable

5. **Mock Types Grid (2x2):**
   - [ ] Grid shows 4 cards in 2x2 layout
   - [ ] Each card has:
     - Icon (Full Mock, Subject, Topic, PYQ)
     - Title text
     - Subtitle text
   - [ ] Cards are touch-friendly (>44px tap target)
   - [ ] Visual feedback on tap

6. **Previous Attempts:**
   - [ ] Shows "Previous Attempts" section (if mock history exists)
   - [ ] OR shows "Last Attempt" section
   - [ ] Displays mock name
   - [ ] Shows accuracy percentage
   - [ ] Shows trend indicator (↑ Improving, → Stable, ↓ Practice)
   - [ ] Trend color correct (green/gray/red)

7. **Available Mocks List:**
   - [ ] Shows list of mocks
   - [ ] Each mock shows:
     - Title
     - Duration and question count
     - Difficulty badge
   - [ ] Can scroll through list
   - [ ] Tapping a mock starts the mock flow

8. **Performance:**
   - [ ] No lag or jank when scrolling
   - [ ] Search filtering instant/responsive
   - [ ] Tap response immediate
   - [ ] No memory leaks (battery drain)

9. **Console/Debugging:**
   - [ ] No JavaScript errors
   - [ ] No API errors
   - [ ] Network requests successful (DevTools → Network or Expo dev tools)

---

## 🔍 DETAILED VISUAL INSPECTION

### Typography
- [ ] Page title "Mock Center"
  - Size: Large (22px or equivalent)
  - Weight: Bold (700)
  - Color: White (#fff)
  
- [ ] Subtitle text
  - Size: Small (~14px)
  - Color: Slate-400 (#94a3b8)
  - Spacing: 4px below title

- [ ] Mock type titles
  - Size: Small (~14px)
  - Weight: Semibold (600)
  - Color: White

- [ ] All text readable, no overlap

### Colors

- [ ] Search bar
  - Background: Transparent with slight white overlay (~6-8%)
  - Border: White with low opacity (~10%)
  - Icon: Slate-500 (#64748b)

- [ ] Live Test Hero Card
  - Gradient: Orange-500 (#f97316) to Orange-600 (#ea580c)
  - Text: White
  - Button: White bg with orange text

- [ ] Mock Type Cards
  - Background: White with low opacity (~5-8%)
  - Border Color: White low opacity (~8-10%)
  - Icon: Orange-300 (#fdba74)

- [ ] Previous Attempts Card
  - Background: White/5 to /8
  - Border: White/8 to /10
  - Text: White/slate-400

### Spacing & Layout

- [ ] Title to subtitle: 4px (mt-1)
- [ ] Subtitle to search: ~8px
- [ ] Search to hero: 16px (space-y-4)
- [ ] Between major sections: 16px
- [ ] Card padding: 14-18px
- [ ] Icon to text: 8px
- [ ] Grid gap: 12px (gap-3)

### Shadows & Depth

- [ ] Hero card has shadow (shadow-2xl shadow-orange-500/20)
- [ ] Cards have subtle shadows (shadow-md or similar)
- [ ] No excessive drop shadows

### Borders & Corners

- [ ] Search bar: Rounded 3xl (24px radius)
- [ ] Hero card: Rounded 4xl (28px radius)
- [ ] Mock type cards: Rounded 3xl (24px radius)
- [ ] Attempt cards: Rounded 2xl (16px radius)

---

## 🐛 COMMON ISSUES & FIXES

### Issue: Page is blank
**Fix:**
- Check browser console (F12 → Console)
- Verify Laravel server is running (`php artisan serve --port=8000`)
- Check if user is logged in
- Clear browser cache (Ctrl+Shift+Delete)

### Issue: Search bar doesn't work
**Fix:**
- Check console for JavaScript errors
- Verify mock_library has data in bootstrap
- Test search with a mock title that exists

### Issue: Hero card gradient not showing
**Fix:**
- Check if Tailwind CSS compiled correctly
- Inspect element (F12 → Inspector) and check computed styles
- Gradient class: `bg-gradient-to-br from-orange-500 to-orange-600`

### Issue: Mobile layout is broken
**Fix:**
- Check viewport META tag in HTML: `<meta name="viewport" content="width=device-width, initial-scale=1">`
- Clear cache and rebuild
- Test with actual mobile device (not just emulator)

### Issue: Icons not showing
**Fix:**
- Check lucide-react package is installed: `npm list lucide-react`
- Verify Search icon is imported in student-app.jsx
- Clear node_modules and reinstall: `rm -rf node_modules && npm install`

### Issue: API errors in console
**Fix:**
- Verify Laravel API endpoints are correct
- Check if authentication tokens are valid
- Inspect network requests (DevTools → Network tab)
- Check Laravel logs: `tail -f storage/logs/laravel.log`

---

## 📸 SCREENSHOT DOCUMENTATION

### What to capture for Phase 2

1. **Desktop Full Page**
   - 1920x1080 resolution
   - Show entire mock center page
   - Save as: `mock-center-desktop-1920.png`

2. **Tablet View**
   - 768x1024 resolution
   - Show mock center page
   - Save as: `mock-center-tablet-768.png`

3. **Mobile Port**
   - 360x667 resolution (iPhone SE size)
   - Show mock center page
   - Save as: `mock-center-mobile-360.png`

4. **Mobile Landscape**
   - 667x360 resolution
   - Show mock center page
   - Save as: `mock-center-mobile-landscape.png`

5. **Mobile App Screenshot**
   - From real device or emulator
   - Show mock center screen
   - Save as: `mock-center-app.png`

6. **Component Details**
   - Close-up of mock types grid
   - Close-up of hero card
   - Close-up of search bar
   - Save individually

### Screenshot Command (Web)

Using Puppeteer or similar:
```bash
# Take screenshot at specific viewport
npm run screenshot:desktop
npm run screenshot:tablet
npm run screenshot:mobile
```

### Screenshot Command (Mobile App)

Using device screenshot tools:
```bash
# iOS
xcrun simctl io booted screenshot mock-center.png

# Android
adb shell screencap -p /sdcard/mock-center.png
adb pull /sdcard/mock-center.png ./artifacts/screenshots/
```

---

## ✅ SIGN-OFF CHECKLIST

Once all tests pass, confirm:

- [ ] Desktop view looks correct (1920px)
- [ ] Tablet view responsive (768px)
- [ ] Mobile view functional (360px)
- [ ] Mobile app renders correctly
- [ ] Search functionality works
- [ ] No console errors
- [ ] No API errors
- [ ] All text visible and readable
- [ ] Colors match design
- [ ] Spacing matches design
- [ ] Touch targets large enough (>44px)
- [ ] Hover states working
- [ ] Navigation working
- [ ] Screenshots captured

### Final Sign-Off

```
Date: _________________
Tester: _______________
Status: [ ] PASS [ ] FAIL
Notes: _______________________________________________
```

---

## 📞 NEXT STEPS

### If All Tests Pass ✅
1. Deploy to staging environment
2. Run end-to-end tests
3. Deploy to production
4. Monitor user feedback

### If Tests Fail ❌
1. Document issues
2. Create tickets for each issue
3. Fix in new PR
4. Re-test in Phase 2

### Phase 2 TODO
- [ ] Update Practice page UI/UX
- [ ] Update Revision page UI/UX
- [ ] Update Progress page UI/UX
- [ ] Update Profile page UI/UX
- [ ] Test all pages together
- [ ] Performance optimization
- [ ] Accessibility audit

---

**Last Updated:** April 18, 2026  
**Ready for Testing:** ✅ YES

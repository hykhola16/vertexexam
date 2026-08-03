import React, { useEffect, useMemo, useRef, useState } from 'react';
import clsx from 'clsx';
import { useLocation, useNavigate } from 'react-router-dom';
import {
    BadgeInfo,
    Bell,
    BookOpen,
    ChevronDown,
    ChevronRight,
    CircleAlert,
    Crown,
    Gauge,
    Gift,
    HelpCircle,
    Lock,
    LogOut,
    Mail,
    MessageSquare,
    Pencil,
    Plus,
    ReceiptText,
    ShieldCheck,
    Sparkles,
    Sun,
    TimerReset,
    Trash2,
    UserRound,
    Wallet,
    Moon,
} from 'lucide-react';
import {
    StudentDetailHeader,
    StudentHeaderIconButton,
    StudentMainHeader,
    appendClientAssetVersion,
    countUnreadNotifications,
    getActionErrorMessage,
    getInitials,
    normalizeProfilePhoneValue,
    profileStateDistricts,
    profileVersion,
} from '../app/StudentAppRoot';

function ProfilePage({
    bootstrap,
    busy,
    onOpenUpgrade,
    onSave,
    onVerifyProfileUpdate,
    onResendProfileUpdateOtp,
    onChangePassword,
    onRequestAccountDeletion,
    onWithdrawAccountDeletion,
    onLogout,
    theme = 'light',
    onToggleTheme,
    onOpenNotifications,
    notificationUnreadCount = 0,
}) {
    const location = useLocation();
    const navigate = useNavigate();
    const initialState = profileStateDistricts[bootstrap.user.state] ? bootstrap.user.state : '';
    const initialDistrict = initialState && profileStateDistricts[initialState]?.includes(bootstrap.user.district || '')
        ? bootstrap.user.district
        : '';
    const [screen, setScreen] = useState('main');
    const [notice, setNotice] = useState('');
    const [avatarFile, setAvatarFile] = useState(null);
    const [avatarPreview, setAvatarPreview] = useState(bootstrap.user.avatar_url || '');
    const [avatarUploadProgress, setAvatarUploadProgress] = useState(null);
    const [profileForm, setProfileForm] = useState({
        name: bootstrap.user.name || '',
        phone: bootstrap.user.phone || '',
        state: initialState,
        district: initialDistrict,
        selected_exam_id: String(bootstrap.catalog.exam_id || bootstrap.catalog.exams?.[0]?.id || ''),
    });
    const [passwordForm, setPasswordForm] = useState({
        old_password: '',
        new_password: '',
        confirm_password: '',
    });
    const [passwordErrors, setPasswordErrors] = useState({});
    const [accountDeletionRequest, setAccountDeletionRequest] = useState(bootstrap.user.account_deletion_request || null);
    const [profileUpdateVerification, setProfileUpdateVerification] = useState(bootstrap.user.profile_update_verification || null);
    const [profileOtp, setProfileOtp] = useState('');
    const [profileOtpBusy, setProfileOtpBusy] = useState(false);
    const [deleteConfirmVisible, setDeleteConfirmVisible] = useState(false);
    const [deleteBusy, setDeleteBusy] = useState(false);
    const [deleteErrors, setDeleteErrors] = useState({});
    const [deleteForm, setDeleteForm] = useState({
        current_password: '',
        confirmation: '',
    });
    const [logoutConfirmVisible, setLogoutConfirmVisible] = useState(false);
    const [examChangeConfirmVisible, setExamChangeConfirmVisible] = useState(false);
    const [examChangeTarget, setExamChangeTarget] = useState(null);
    const editAvatarInputRef = useRef(null);
    const committedExamIdRef = useRef(String(bootstrap.catalog.exam_id || bootstrap.user.selected_exam_id || ''));
    const isPremium = bootstrap.user.plan_type === 'premium';
    const examOptions = getProfileExamOptions(bootstrap);
    const districtOptions = useMemo(() => profileStateDistricts[profileForm.state] || [], [profileForm.state]);
    const ThemeIcon = theme === 'light' ? Moon : Sun;
    const branding = bootstrap.platform?.branding || null;
    const logoUrl = branding?.app_logo_url || branding?.website_logo_url || null;
    const brandInitial = branding?.brand_initial || getInitials(bootstrap.user?.name || 'Vertex Exam').slice(0, 1);
    const unreadCount = Number(notificationUnreadCount || bootstrap.notifications_meta?.unread_count || countUnreadNotifications(bootstrap.notifications || []));
    const profileName = bootstrap.user?.name || 'Student';
    const firstName = bootstrap.user?.name?.split(' ')?.[0] || 'Student';
    const selectedExamOption = examOptions.find((exam) => String(exam.value) === String(profileForm.selected_exam_id));
    const selectedExamLabel = selectedExamOption
        ? `${selectedExamOption.label} Aspirant`
        : (bootstrap.user?.selected_exam ? `${bootstrap.user.selected_exam} Aspirant` : '--');
    const planLabel = formatProfilePlanLabel(bootstrap.user.plan_type);
    const planEndsAt = formatProfileDateLabel(bootstrap.user.premium_ends_at || bootstrap.user.trial_ends_at || null);
    const coinsBalance = toNonNegativeNumber(bootstrap.user?.coins_left ?? bootstrap.user?.coins ?? bootstrap.wallet?.coins_balance ?? bootstrap.referral?.coins ?? null, null);
    const coinsLine = formatCoins(bootstrap.user, bootstrap.wallet);
    const pricingPreview = useMemo(() => buildProfilePricingPreview(bootstrap.pricing), [bootstrap.pricing]);

    useEffect(() => {
        const nextCommittedExamId = String(bootstrap.catalog.exam_id || bootstrap.user.selected_exam_id || '');
        if (nextCommittedExamId) {
            committedExamIdRef.current = nextCommittedExamId;
        }
    }, [bootstrap.catalog.exam_id, bootstrap.user.selected_exam_id]);

    useEffect(() => {
        const params = new URLSearchParams(location.search || '');
        const switchExamId = params.get('switch_exam_id');
        if (!switchExamId) {
            return;
        }

        const matchedExam = examOptions.find((exam) => String(exam.value) === String(switchExamId));
        if (!matchedExam) {
            navigate('/profile', { replace: true });
            return;
        }

        if (String(committedExamIdRef.current || '') === String(matchedExam.value || '')) {
            navigate('/profile', { replace: true });
            return;
        }

        setScreen('edit');
        setProfileForm((current) => ({ ...current, selected_exam_id: String(matchedExam.value) }));
        setExamChangeTarget(matchedExam);
        setExamChangeConfirmVisible(true);
        navigate('/profile', { replace: true });
    }, [examOptions, location.search, navigate]);

    const dailyLimitLabel = getProfileDailyLimitLabel(bootstrap.plan_rule);
    const termsUrl = buildProfileWebsiteUrl('/terms-and-conditions');
    const privacyUrl = buildProfileWebsiteUrl('/privacy-policy');
    const contactUsUrl = buildProfileWebsiteUrl('/contact-us');
    const refundCancellationUrl = buildProfileWebsiteUrl('/refund-and-cancellation');
    const supportEmail = `${branding?.support_email || bootstrap?.platform?.branding?.support_email || ''}`.trim();
    const supportWhatsapp = `${branding?.support_whatsapp || bootstrap?.platform?.branding?.support_whatsapp || ''}`.trim();
    const faqUrl = `${branding?.faq_url || bootstrap?.platform?.branding?.faq_url || ''}`.trim();
    const supportWhatsappUrl = supportWhatsapp ? `https://wa.me/${supportWhatsapp.replace(/\D+/g, '')}` : '';
    const versionLabel = profileVersion || '--';
    const planButtonLabel = isPremium ? 'Plan History' : 'Upgrade Plan';
    const planDateLabel = isPremium ? planEndsAt : 'Not available';
    const heroBadgeLabel = isPremium ? 'Premium User' : `${planLabel} Plan`;
    const planCardTitle = pricingPreview.length
        ? (isPremium ? 'Live Renewal Pricing' : 'Live Upgrade Pricing')
        : (isPremium ? 'Plan Details' : 'Upgrade Plan');
    const referralInvite = buildReferralInvitePayload(bootstrap.user, branding);
    const invitedCount = Number(bootstrap.referral?.invited || 0);
    const convertedCount = Number(bootstrap.referral?.converted || 0);
    const premiumDaysEarned = Number(bootstrap.referral?.premium_days_earned || 0);
    const referralMetricItems = [
        { key: 'invited', label: 'Invited', value: invitedCount },
        { key: 'converted', label: 'Converted', value: convertedCount },
        { key: 'premium-days', label: 'Premium Days', value: premiumDaysEarned },
    ];
    const signupRewardCoins = Number(bootstrap.referral?.reward_rules?.signup_coins || 2);
    const halfYearlyReferralDays = Number(bootstrap.referral?.reward_rules?.half_yearly_premium_days || 15);
    const yearlyReferralDays = Number(bootstrap.referral?.reward_rules?.yearly_premium_days || 30);
    const deletionScheduledLabel = formatProfileDateLabel(accountDeletionRequest?.scheduled_for);
    const summaryBlocks = [
        { key: 'coins', label: 'Coins Left', value: coinsBalance === null ? '--' : String(coinsBalance), icon: Wallet, tone: 'orange' },
        { key: 'plan', label: 'Plan Status', value: planLabel || '--', icon: Crown, tone: 'orange' },
        { key: 'limit', label: 'Daily Limit', value: dailyLimitLabel, icon: Gauge, tone: 'orange' },
    ];
    const accountSummaryRows = [
        { label: 'Plan', value: planLabel || '--', icon: Crown, tone: 'orange' },
        { label: 'Valid Till', value: planEndsAt === '--' ? 'Not available' : planEndsAt, icon: TimerReset, tone: 'purple' },
        { label: 'Coins Left', value: coinsBalance === null ? '--' : `${coinsBalance} coins`, icon: Wallet, tone: 'gold' },
        { label: 'Daily Limit', value: dailyLimitLabel, icon: Gauge, tone: 'green' },
    ];

    const openExternalUrl = (url, fallbackMessage) => {
        if (!url) {
            setNotice(fallbackMessage);
            return;
        }

        if (/^mailto:/i.test(url)) {
            window.location.assign(url);
            return;
        }

        try {
            const parsedUrl = new URL(url, window.location.origin);
            if (parsedUrl.origin === window.location.origin) {
                window.location.assign(parsedUrl.toString());
                return;
            }
        } catch {
            // Fall through to popup/open handling below.
        }

        const opened = window.open(url, '_blank', 'noopener,noreferrer');
        if (!opened) {
            window.location.assign(url);
        }
    };

    const handleManagePlan = () => {
        if (bootstrap.upgrade?.manage_url) {
            window.location.assign(bootstrap.upgrade.manage_url);
            return;
        }

        onOpenUpgrade?.('Account upgrades are managed securely on the website.');
    };

    const requestExamChange = (nextExamId) => {
        const normalizedExamId = String(nextExamId || '').trim();
        if (!normalizedExamId) {
            return;
        }

        const matchedExam = examOptions.find((exam) => String(exam.value) === normalizedExamId);
        if (!matchedExam) {
            setNotice('Selected exam is not available right now.');
            return;
        }

        if (String(committedExamIdRef.current || '') === normalizedExamId) {
            setExamChangeConfirmVisible(false);
            setExamChangeTarget(null);
            setProfileForm((current) => ({ ...current, selected_exam_id: normalizedExamId }));
            return;
        }

        setProfileForm((current) => ({ ...current, selected_exam_id: normalizedExamId }));
        setExamChangeTarget(matchedExam);
        setExamChangeConfirmVisible(true);
    };

    const cancelExamChange = () => {
        setProfileForm((current) => ({ ...current, selected_exam_id: String(committedExamIdRef.current || '') }));
        setExamChangeTarget(null);
        setExamChangeConfirmVisible(false);
    };

    const confirmExamChange = async () => {
        if (!examChangeTarget?.value) {
            cancelExamChange();
            return;
        }

        setExamChangeConfirmVisible(false);

        try {
            await submitProfile({ selected_exam_id: String(examChangeTarget.value) });
        } finally {
            setExamChangeTarget(null);
        }
    };

    const handleContactSupport = () => {
        if (supportWhatsappUrl) {
            openExternalUrl(supportWhatsappUrl, 'Support contact is not configured yet.');
            return;
        }

        if (supportEmail) {
            openExternalUrl(`mailto:${supportEmail}`, 'Support contact is not configured yet.');
            return;
        }

        setNotice('Support contact is not configured yet.');
    };

    const handleReportIssue = () => {
        if (supportEmail) {
            openExternalUrl(`mailto:${supportEmail}?subject=${encodeURIComponent('Vertex Exam App Issue')}`, 'Issue reporting is not configured yet.');
            return;
        }

        setNotice('Issue reporting is not configured yet.');
    };

    const handleBillingHelp = () => {
        if (refundCancellationUrl) {
            openExternalUrl(refundCancellationUrl, 'Refund and cancellation page is not available right now.');
            return;
        }

        if (supportEmail) {
            openExternalUrl(`mailto:${supportEmail}?subject=${encodeURIComponent('Refund / Cancellation / Billing Help')}`, 'Billing help contact is not configured yet.');
            return;
        }

        setNotice('Billing help contact is not configured yet.');
    };

    const handleShareReferral = async () => {
        const result = await shareReferralInvite(referralInvite);

        if (result === 'copied_message') {
            setNotice('Referral invite copied. Share it with your friends.');
            return;
        }

        if (result === 'shared') {
            setNotice('Referral invite opened.');
            return;
        }

        if (result === 'missing') {
            setNotice('Referral code is not available right now.');
            return;
        }

        if (result === 'unsupported') {
            setNotice('Sharing is not supported on this device right now.');
        }
    };

    const handleCopyReferralCode = async () => {
        if (!referralInvite.referralCode) {
            setNotice('Referral code is not available right now.');
            return;
        }

        const copied = await copyTextToClipboard(referralInvite.referralCode);
        setNotice(copied ? 'Referral code copied.' : 'Could not copy referral code right now.');
    };

    const handleLogoutConfirm = async () => {
        try {
            await onLogout();
            setLogoutConfirmVisible(false);
        } catch {
            setLogoutConfirmVisible(false);
        }
    };

    useEffect(() => {
        if (profileForm.district && !districtOptions.includes(profileForm.district)) {
            setProfileForm((current) => current.district ? {
                ...current,
                district: '',
            } : current);
        }
    }, [districtOptions, profileForm.district]);

    useEffect(() => {
        if (avatarFile) {
            return undefined;
        }

        setAvatarPreview(bootstrap.user.avatar_url || '');
        return undefined;
    }, [avatarFile, bootstrap.user.avatar_url]);

    useEffect(() => {
        setAccountDeletionRequest(bootstrap.user.account_deletion_request || null);
    }, [bootstrap.user.account_deletion_request]);

    useEffect(() => {
        setProfileUpdateVerification(bootstrap.user.profile_update_verification || null);
    }, [bootstrap.user.profile_update_verification]);

    useEffect(() => {
        if (!notice) return undefined;
        const timeout = window.setTimeout(() => setNotice(''), 2200);
        return () => window.clearTimeout(timeout);
    }, [notice]);

    const profilePhoneChanged = normalizeProfilePhoneValue(profileForm.phone, bootstrap.user.phone_country_code)
        !== normalizeProfilePhoneValue(bootstrap.user.phone, bootstrap.user.phone_country_code);
    const profilePrimaryActionLabel = profileUpdateVerification
        ? 'Submit Changes'
        : (profilePhoneChanged ? 'Send OTP' : 'Submit Changes');
    const profilePrimaryActionBusyLabel = profileUpdateVerification
        ? 'Submitting...'
        : (profilePhoneChanged ? 'Sending OTP...' : 'Submitting...');

    const onAvatarSelected = (event) => {
        const file = event.target.files?.[0];
        if (!file) return;

        setAvatarFile(file);
        setAvatarPreview(URL.createObjectURL(file));
        setAvatarUploadProgress(null);
    };

    const submitProfile = async (overrides = {}) => {
        const selectedExamId = overrides.selected_exam_id ?? profileForm.selected_exam_id;
        const payload = new FormData();
        payload.append('name', profileForm.name);
        payload.append('phone', profileForm.phone);
        payload.append('state', profileForm.state);
        payload.append('district', profileForm.district);
        payload.append('selected_exam_id', selectedExamId);
        payload.append('preferred_language', bootstrap.user.preferred_language || 'english');
        if (bootstrap.user.target_exam_date) {
            payload.append('target_exam_date', bootstrap.user.target_exam_date);
        }
        if (avatarFile) {
            payload.append('avatar', avatarFile);
        }

        try {
            if (avatarFile) {
                setAvatarUploadProgress(0);
            } else {
                setAvatarUploadProgress(null);
            }

            const response = await onSave(payload, {
                onProgress: (event) => {
                    const total = Number(event?.total || 0);
                    const loaded = Number(event?.loaded || 0);
                    if (total > 0) {
                        setAvatarUploadProgress(Math.max(0, Math.min(100, Math.round((loaded / total) * 100))));
                    }
                },
            });
            if (avatarFile) {
                setAvatarUploadProgress(100);
                await new Promise((resolve) => window.setTimeout(resolve, 320));
            }
            setAvatarUploadProgress(null);
            setAvatarFile(null);
            const refreshedBootstrap = response?.bootstrap || null;
            const refreshedUser = refreshedBootstrap?.user || null;
            const refreshedCatalog = refreshedBootstrap?.catalog || null;
            const refreshedInitialState = profileStateDistricts[refreshedUser?.state] ? refreshedUser.state : '';
            const refreshedInitialDistrict = refreshedInitialState && profileStateDistricts[refreshedInitialState]?.includes(refreshedUser?.district || '')
                ? refreshedUser.district
                : '';
            if (refreshedUser) {
                setProfileForm({
                    name: refreshedUser.name || '',
                    phone: refreshedUser.phone || '',
                    state: refreshedInitialState,
                    district: refreshedInitialDistrict,
                    selected_exam_id: String(refreshedCatalog?.exam_id || profileForm.selected_exam_id || ''),
                });
                committedExamIdRef.current = String(refreshedCatalog?.exam_id || refreshedUser?.selected_exam_id || profileForm.selected_exam_id || '');
                const latestAvatarUrl = appendClientAssetVersion(refreshedUser?.avatar_url || '', Date.now());
                if (latestAvatarUrl) {
                    setAvatarPreview(latestAvatarUrl);
                }
            }
            setProfileUpdateVerification(response?.verification || null);
            setProfileOtp('');
            if (response?.status === 'saved') {
                setScreen('main');
                setNotice(response?.message || 'Profile updated successfully.');
                return;
            }
            setNotice(response?.message || 'OTP sent to your WhatsApp number. Verify it to save phone number changes.');
        } catch (error) {
            setAvatarUploadProgress(null);
            setNotice(error?.response?.data?.message || error?.response?.data?.errors?.name?.[0] || error?.response?.data?.errors?.preferred_language?.[0] || 'Unable to update profile.');
        }
    };

    const submitProfileOtp = async () => {
        if (!profileUpdateVerification?.verification_token) {
            setNotice('No active profile update verification was found.');
            return;
        }

        const normalizedOtp = `${profileOtp || ''}`.replace(/\D+/g, '').slice(0, 6);

        if (!normalizedOtp) {
            setNotice('Enter the OTP sent to your WhatsApp number.');
            return;
        }

        try {
            setProfileOtpBusy(true);
            const response = await onVerifyProfileUpdate?.({
                verification_token: profileUpdateVerification.verification_token,
                otp: normalizedOtp,
            });
            const refreshedBootstrap = response?.bootstrap || null;
            const refreshedUser = refreshedBootstrap?.user || null;
            const refreshedCatalog = refreshedBootstrap?.catalog || null;
            const refreshedInitialState = profileStateDistricts[refreshedUser?.state] ? refreshedUser.state : '';
            const refreshedInitialDistrict = refreshedInitialState && profileStateDistricts[refreshedInitialState]?.includes(refreshedUser?.district || '')
                ? refreshedUser.district
                : '';
            const latestAvatarUrl = appendClientAssetVersion(refreshedUser?.avatar_url || '', Date.now());
            if (latestAvatarUrl) {
                setAvatarPreview(latestAvatarUrl);
            }
            if (refreshedUser) {
                setProfileForm({
                    name: refreshedUser.name || '',
                    phone: refreshedUser.phone || '',
                    state: refreshedInitialState,
                    district: refreshedInitialDistrict,
                    selected_exam_id: String(refreshedCatalog?.exam_id || profileForm.selected_exam_id || ''),
                });
                committedExamIdRef.current = String(refreshedCatalog?.exam_id || refreshedUser?.selected_exam_id || profileForm.selected_exam_id || '');
            }
            setAvatarFile(null);
            setProfileUpdateVerification(null);
            setProfileOtp('');
            setScreen('main');
            setNotice(response?.message || 'Profile updated successfully.');
        } catch (error) {
            const actionMessage = getActionErrorMessage(error, 'Unable to verify profile OTP.');
            setNotice(actionMessage);

            const verificationError = error?.response?.data?.errors?.verification_token?.[0] || '';
            if (verificationError) {
                setProfileUpdateVerification(null);
            }
        } finally {
            setProfileOtpBusy(false);
        }
    };

    const resendProfileOtp = async () => {
        if (!profileUpdateVerification?.verification_token) {
            setNotice('No active profile update verification was found.');
            return;
        }

        try {
            const response = await onResendProfileUpdateOtp?.({
                verification_token: profileUpdateVerification.verification_token,
            });
            setProfileUpdateVerification(response?.verification || profileUpdateVerification);
            setNotice(response?.message || 'A fresh OTP has been sent to your WhatsApp number.');
        } catch (error) {
            setNotice(getActionErrorMessage(error, 'Unable to resend OTP right now.'));
        }
    };

    const submitPassword = async () => {
        const errors = validateProfilePasswordForm(passwordForm);
        setPasswordErrors(errors);
        if (Object.keys(errors).length > 0) {
            return;
        }

        try {
            await onChangePassword({
                old_password: passwordForm.old_password,
                new_password: passwordForm.new_password,
                new_password_confirmation: passwordForm.confirm_password,
            });
            setPasswordForm({
                old_password: '',
                new_password: '',
                confirm_password: '',
            });
            setPasswordErrors({});
            setNotice('Password updated successfully.');
            setScreen('main');
        } catch (error) {
            setNotice(error?.response?.data?.message || error?.response?.data?.errors?.old_password?.[0] || error?.response?.data?.errors?.new_password?.[0] || 'Unable to update password.');
            setPasswordErrors((current) => ({
                ...current,
                old_password: error?.response?.data?.message || error?.response?.data?.errors?.old_password?.[0] || 'Unable to update password.',
            }));
        }
    };

    const closeDeleteRequestModal = () => {
        setDeleteConfirmVisible(false);
        setDeleteErrors({});

        if (!accountDeletionRequest) {
            setDeleteForm({
                current_password: '',
                confirmation: '',
            });
        }
    };

    const submitDeleteRequest = async () => {
        const nextErrors = {};

        if (!deleteForm.current_password.trim()) {
            nextErrors.current_password = 'Enter your current password.';
        }

        if (deleteForm.confirmation.trim() !== 'DELETE') {
            nextErrors.confirmation = 'Type DELETE to confirm account deletion.';
        }

        setDeleteErrors(nextErrors);
        if (Object.keys(nextErrors).length > 0) {
            return;
        }

        try {
            setDeleteBusy(true);
            const response = await onRequestAccountDeletion?.({
                current_password: deleteForm.current_password,
                confirmation: deleteForm.confirmation,
            });

            setAccountDeletionRequest(response?.deletion_request || null);
            setDeleteForm({
                current_password: '',
                confirmation: '',
            });
            setDeleteErrors({});
            setNotice(response?.message || 'Your account deletion has been scheduled.');
        } catch (error) {
            setDeleteErrors({
                current_password: error?.response?.data?.errors?.current_password?.[0] || '',
                confirmation: error?.response?.data?.errors?.confirmation?.[0] || '',
            });
            setNotice(getActionErrorMessage(error, 'Unable to schedule account deletion.'));
        } finally {
            setDeleteBusy(false);
        }
    };

    const withdrawDeleteRequest = async () => {
        try {
            setDeleteBusy(true);
            await onWithdrawAccountDeletion?.();
            setAccountDeletionRequest(null);
            setDeleteConfirmVisible(false);
            setDeleteForm({
                current_password: '',
                confirmation: '',
            });
            setDeleteErrors({});
            setNotice('Your account deletion request has been withdrawn.');
        } catch (error) {
            setNotice(getActionErrorMessage(error, 'Unable to withdraw the delete request.'));
        } finally {
            setDeleteBusy(false);
        }
    };

    if (screen === 'edit') {
        return (
            <ProfileSubScreen
                title="Edit Profile"
                onBack={() => setScreen('main')}
                footer={(
                    <button
                        type="button"
                        disabled={busy || profileOtpBusy}
                        onClick={profilePhoneChanged && profileUpdateVerification ? submitProfileOtp : submitProfile}
                        className="w-full rounded-[14px] px-4 py-3 text-sm font-semibold text-white transition duration-150 active:scale-[0.98]"
                        style={{ background: 'var(--accent)' }}
                    >
                        {(busy || profileOtpBusy) ? profilePrimaryActionBusyLabel : profilePrimaryActionLabel}
                    </button>
                )}
            >
                <div className="flex items-center gap-4 rounded-[18px] border p-4" style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)' }}>
                    <ProfileAvatar avatarUrl={avatarPreview} name={profileForm.name} editable onTrigger={() => editAvatarInputRef.current?.click()} uploadProgress={avatarUploadProgress} />
                    <div className="min-w-0 flex-1">
                        <p className="text-base font-semibold" style={{ color: 'var(--text-strong)' }}>{profileForm.name}</p>
                        <p className="mt-1 text-xs" style={{ color: 'var(--text-soft)' }}>Upload or change your profile image</p>
                    </div>
                    <input ref={editAvatarInputRef} type="file" accept="image/*" className="hidden" onChange={onAvatarSelected} />
                </div>

                <div className="space-y-3">
                    <ProfileInput label="Name" value={profileForm.name} onChange={(event) => setProfileForm((current) => ({ ...current, name: event.target.value }))} />
                    <ProfileInput label="WhatsApp Number" value={profileForm.phone} onChange={(event) => setProfileForm((current) => ({ ...current, phone: event.target.value }))} inputMode="numeric" />
                    <ProfileInput label="Email ID" value={bootstrap.user.email || ''} readOnly disabled />
                    <p className="rounded-[14px] border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        Contact support to edit the email id.
                    </p>
                    <ProfileSelect
                        label="State"
                        value={profileForm.state}
                        placeholder="Select State"
                        onChange={(value) => setProfileForm((current) => ({ ...current, state: value, district: '' }))}
                        options={Object.keys(profileStateDistricts).map((state) => ({ value: state, label: state }))}
                    />
                    <ProfileSelect
                        label="District"
                        value={profileForm.district}
                        placeholder={profileForm.state ? 'Select District' : 'Select State First'}
                        onChange={(value) => setProfileForm((current) => ({ ...current, district: value }))}
                        options={districtOptions.map((district) => ({ value: district, label: district }))}
                        disabled={!profileForm.state}
                    />
                    <ProfileSelect
                        label="Target Exam"
                        value={profileForm.selected_exam_id}
                        onChange={(value) => requestExamChange(value)}
                        options={examOptions}
                    />
                    <p className="rounded-[14px] border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-900">
                        WhatsApp OTP is required only when you change your mobile number.
                    </p>
                    {profileUpdateVerification ? (
                        <div className="space-y-3 rounded-[18px] border border-orange-200 bg-orange-50 p-4">
                            <div>
                                <h3 className="text-[15px] font-semibold text-orange-900">Verify Profile Changes</h3>
                                <p className="mt-1 text-sm text-orange-800">
                                    OTP sent to {profileUpdateVerification.destination || 'your WhatsApp number'}. Enter it below, then press Submit Changes to finish saving your mobile number update.
                                </p>
                            </div>
                            <div className="space-y-3">
                                <ProfileInput label="OTP" value={profileOtp} onChange={(event) => setProfileOtp(event.target.value)} inputMode="numeric" maxLength={6} />
                                <div className="flex flex-wrap gap-3">
                                    <button type="button" className="ve-profile-modal__button is-cancel" onClick={resendProfileOtp} disabled={busy || profileOtpBusy}>
                                        Resend OTP
                                    </button>
                                </div>
                            </div>
                        </div>
                    ) : null}
                </div>
            </ProfileSubScreen>
        );
    }

    if (screen === 'password') {
        return (
            <ProfileSubScreen
                title="Change Password"
                onBack={() => setScreen('main')}
                footer={(
                    <button
                        type="button"
                        disabled={busy}
                        onClick={submitPassword}
                        className="w-full rounded-[14px] px-4 py-3 text-sm font-semibold text-white transition duration-150 active:scale-[0.98]"
                        style={{ background: 'var(--accent)' }}
                    >
                        {busy ? 'Saving...' : 'Save Changes'}
                    </button>
                )}
            >
                <div className="space-y-3">
                    <ProfileInput label="Old Password" type="password" value={passwordForm.old_password} onChange={(event) => setPasswordForm((current) => ({ ...current, old_password: event.target.value }))} error={passwordErrors.old_password} />
                    <ProfileInput label="New Password" type="password" value={passwordForm.new_password} onChange={(event) => setPasswordForm((current) => ({ ...current, new_password: event.target.value }))} error={passwordErrors.new_password} />
                    <ProfileInput label="Confirm Password" type="password" value={passwordForm.confirm_password} onChange={(event) => setPasswordForm((current) => ({ ...current, confirm_password: event.target.value }))} error={passwordErrors.confirm_password} />
                    <div className="rounded-[16px] border p-3" style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)' }}>
                        <p className="text-[12px] font-semibold" style={{ color: 'var(--text-strong)' }}>Password rules</p>
                        <div className="mt-2 space-y-1 text-[12px]" style={{ color: 'var(--text-soft)' }}>
                            <p>Minimum 8 characters</p>
                            <p>Include at least 1 number</p>
                            <p>Include at least 1 special character</p>
                        </div>
                    </div>
                </div>
            </ProfileSubScreen>
        );
    }

    return (
        <div className="ve-profile-page">
            <StudentMainHeader
                tone="profile"
                branding={branding}
                title="Profile"
                subtitle="Manage your account."
                actions={(
                    <>
                        <StudentHeaderIconButton label="Toggle theme" onClick={() => onToggleTheme?.()}>
                            <ThemeIcon className="h-5 w-5" />
                        </StudentHeaderIconButton>
                        <StudentHeaderIconButton
                            label="Notifications"
                            onClick={() => onOpenNotifications?.()}
                            className="student-header__desktop-action student-header__action--notification"
                        >
                            <Bell className="h-5 w-5" />
                            {unreadCount > 0 ? <span className="student-header__dot">{unreadCount > 9 ? '9+' : unreadCount}</span> : null}
                        </StudentHeaderIconButton>
                        <StudentHeaderIconButton
                            label={`Edit profile for ${profileName}`}
                            onClick={() => setScreen('edit')}
                            className="student-header__desktop-action"
                        >
                            <HeaderAvatarBadge avatarUrl={avatarPreview} name={profileName} className="ve-profile-header__profile-badge" />
                        </StudentHeaderIconButton>
                    </>
                )}
            />

            <div className="ve-profile-shell">
                <div className="ve-profile-layout">
                    <main className="ve-profile-main">
                        <section className="ve-profile-hero">
                            <div className="ve-profile-hero__avatar-wrap">
                                {avatarPreview ? (
                                    <img src={avatarPreview} alt={profileForm.name} className="ve-profile-hero__avatar-image" />
                                ) : (
                                    <div className="ve-profile-hero__avatar-fallback">{getInitials(profileForm.name)}</div>
                                )}
                                <button type="button" className="ve-profile-hero__avatar-edit" onClick={() => setScreen('edit')} aria-label="Edit avatar">
                                    {avatarPreview ? <Pencil className="h-3 w-3" /> : <Plus className="h-3 w-3" />}
                                </button>
                            </div>

                            <div className="ve-profile-hero__copy">
                                <h2 className="ve-profile-hero__name">{profileName}</h2>
                                <p className="ve-profile-hero__exam">{selectedExamLabel}</p>
                                <div className="ve-profile-hero__badge-row">
                                    <span className="ve-profile-hero__badge">
                                        <Crown className="h-[13px] w-[13px]" />
                                        <span>{heroBadgeLabel}</span>
                                    </span>
                                </div>
                                <div className="ve-profile-hero__coins">
                                    <Wallet className="h-[14px] w-[14px]" />
                                    <span>{coinsLine}</span>
                                </div>
                            </div>

                            <div className="ve-profile-hero__plan-card">
                                <Sparkles className="ve-profile-hero__plan-icon" />
                                <div className="ve-profile-hero__plan-copy">
                                    <p className="ve-profile-hero__plan-label">{isPremium ? 'Valid Till' : 'Plan Status'}</p>
                                    <strong className="ve-profile-hero__plan-value">{isPremium ? planDateLabel : planLabel}</strong>
                                </div>
                                <button type="button" className="ve-profile-hero__plan-button" onClick={handleManagePlan}>
                                    {planButtonLabel}
                                </button>
                            </div>
                        </section>

                        <section className="ve-profile-summary">
                            <div className="ve-profile-summary__grid">
                                {summaryBlocks.map((item) => (
                                    <div key={item.key} className="ve-profile-summary__block">
                                        <div className="ve-profile-summary__icon-wrap">
                                            <item.icon className="h-[15px] w-[15px]" />
                                        </div>
                                        <div className="ve-profile-summary__copy">
                                            <span className="ve-profile-summary__label">{item.label}</span>
                                            <strong className="ve-profile-summary__value">{item.value || '--'}</strong>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="ve-profile-card">
                            <h3 className="ve-profile-card__title">Refer &amp; Earn</h3>
                            <div
                                className="mt-4 rounded-[22px] border p-4 sm:p-5"
                                style={{
                                    borderColor: 'var(--border-strong)',
                                    background: 'linear-gradient(135deg, color-mix(in srgb, var(--accent) 10%, transparent), color-mix(in srgb, var(--info) 6%, transparent))',
                                }}
                            >
                                <div className="flex items-start gap-3">
                                    <span className="inline-flex h-10 w-10 items-center justify-center rounded-2xl" style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}>
                                        <Gift className="h-5 w-5" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-black" style={{ color: 'var(--text-strong)' }}>Invite friends and unlock rewards</p>
                                        <p className="mt-1 text-sm leading-6" style={{ color: 'var(--text-soft)' }}>
                                            You get {signupRewardCoins} AI coins when a friend registers with your code, {halfYearlyReferralDays} premium days on a half yearly premium purchase, and {yearlyReferralDays} premium days on a yearly premium purchase.
                                        </p>
                                    </div>
                                </div>

                                <div
                                    className="student-profile-referral-metrics"
                                    style={{
                                        borderColor: 'var(--border-strong)',
                                        background: 'color-mix(in srgb, var(--panel-strong) 82%, var(--surface-soft) 18%)',
                                    }}
                                >
                                    {referralMetricItems.map((item) => (
                                        <div key={item.key} className="student-profile-referral-metric">
                                            <p className="student-profile-referral-metric__label" style={{ color: 'var(--text-soft)' }}>{item.label}</p>
                                            <p className="student-profile-referral-metric__value" style={{ color: 'var(--text-strong)' }}>{item.value}</p>
                                        </div>
                                    ))}
                                </div>

                                <div className="mt-4 rounded-2xl border border-dashed px-4 py-3" style={{ borderColor: 'var(--border-strong)', background: 'color-mix(in srgb, var(--panel-strong) 82%, var(--surface-soft) 18%)' }}>
                                    <p className="text-[11px] font-black uppercase tracking-[0.18em]" style={{ color: 'var(--text-soft)' }}>Your Referral Code</p>
                                    <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                                        <strong className="text-lg font-black tracking-[0.18em]" style={{ color: 'var(--text-strong)' }}>{referralInvite.referralCode || '--'}</strong>
                                        <div className="flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                className="inline-flex min-h-[42px] items-center justify-center rounded-2xl border px-4 text-sm font-bold"
                                                style={{ borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', color: 'var(--text-strong)' }}
                                                onClick={handleCopyReferralCode}
                                            >
                                                Copy Code
                                            </button>
                                            <button
                                                type="button"
                                                className="inline-flex min-h-[42px] items-center justify-center rounded-2xl px-4 text-sm font-bold text-white"
                                                style={{ background: 'var(--accent)', boxShadow: 'var(--shadow)' }}
                                                onClick={handleShareReferral}
                                            >
                                                Invite Friends
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section className="ve-profile-card">
                            <h3 className="ve-profile-card__title">Account</h3>
                            <button type="button" className="ve-profile-row" onClick={() => setScreen('edit')}>
                                <span className="ve-profile-row__icon is-purple"><Pencil className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Edit Profile</strong>
                                    <small>Update your personal information</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => setScreen('password')}>
                                <span className="ve-profile-row__icon is-purple"><Lock className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Change Password</strong>
                                    <small>Update your account password</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => setDeleteConfirmVisible(true)}>
                                <span className="ve-profile-row__icon is-orange"><Trash2 className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>{accountDeletionRequest ? 'Withdraw Delete Request' : 'Delete Account'}</strong>
                                    <small>{accountDeletionRequest ? `Scheduled for ${deletionScheduledLabel}` : 'Open delete request form'}</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                        </section>

                        <section className="ve-profile-card">
                            <h3 className="ve-profile-card__title">Support</h3>
                            {supportEmail ? (
                                <button type="button" className="ve-profile-row" onClick={() => openExternalUrl(`mailto:${supportEmail}`, 'Support contact is not configured yet.')}>
                                    <span className="ve-profile-row__icon is-teal"><Mail className="h-[18px] w-[18px]" /></span>
                                    <span className="ve-profile-row__copy">
                                        <strong>{supportEmail}</strong>
                                        <small>Support email address</small>
                                    </span>
                                    <ChevronRight className="ve-profile-row__chevron" />
                                </button>
                            ) : null}
                            <button type="button" className="ve-profile-row" onClick={handleContactSupport}>
                                <span className="ve-profile-row__icon is-blue"><MessageSquare className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Contact Support</strong>
                                    <small>Get help from our support team</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={handleReportIssue}>
                                <span className="ve-profile-row__icon is-orange"><CircleAlert className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Report an Issue</strong>
                                    <small>Report bugs or suggest improvements</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={handleBillingHelp}>
                                <span className="ve-profile-row__icon is-purple"><ReceiptText className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Refund / Cancellation Help</strong>
                                    <small>Help for billing and refunds</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(faqUrl, 'FAQ is not configured yet.')}>
                                <span className="ve-profile-row__icon is-purple"><HelpCircle className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>FAQ</strong>
                                    <small>Frequently asked questions</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                        </section>

                        <section className="ve-profile-card">
                            <h3 className="ve-profile-card__title">About</h3>
                            <button type="button" className="ve-profile-row" onClick={() => setNotice(`App version ${versionLabel}`)}>
                                <span className="ve-profile-row__icon is-slate"><BadgeInfo className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Version {versionLabel}</strong>
                                    <small>You are using the latest version</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(termsUrl, 'Terms page is not available.')}>
                                <span className="ve-profile-row__icon is-purple"><BookOpen className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Terms &amp; Conditions</strong>
                                    <small>Read our terms and conditions</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(privacyUrl, 'Privacy policy is not available.')}>
                                <span className="ve-profile-row__icon is-slate"><ShieldCheck className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Privacy Policy</strong>
                                    <small>Read our privacy policy</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(contactUsUrl, 'Contact us page is not available.')}>
                                <span className="ve-profile-row__icon is-blue"><MessageSquare className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Contact Us</strong>
                                    <small>Open the contact page</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(refundCancellationUrl, 'Refund and cancellation page is not available.')}>
                                <span className="ve-profile-row__icon is-orange"><ReceiptText className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Refund / Cancellation Help</strong>
                                    <small>Read refund and billing help</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                        </section>
                    </main>

                    <aside className="ve-profile-side">
                        <section className="ve-profile-side-card">
                            <h3 className="ve-profile-side-card__title">Account Summary</h3>
                            <div className="ve-profile-side-list">
                                {accountSummaryRows.map((item) => (
                                    <div key={item.label} className="ve-profile-side-list__item">
                                        <span className={clsx('ve-profile-side-list__icon', `is-${item.tone}`)}><item.icon className="h-[16px] w-[16px]" /></span>
                                        <span className="ve-profile-side-list__copy">
                                            <strong>{item.label}</strong>
                                            <small>{item.value || '--'}</small>
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="ve-profile-side-card">
                            <h3 className="ve-profile-side-card__title">{planCardTitle}</h3>
                            <div className="ve-profile-plan-detail">
                                <div className="ve-profile-plan-detail__row">
                                    <span>Plan Name</span>
                                    <strong>{planLabel || '--'}</strong>
                                </div>
                                <div className="ve-profile-plan-detail__row">
                                    <span>{isPremium ? 'Valid Till' : 'Status'}</span>
                                    <strong>{isPremium ? planDateLabel : 'Upgrade available'}</strong>
                                </div>
                                <div className="ve-profile-plan-detail__row">
                                    <span>Manage</span>
                                    <strong>{bootstrap.upgrade?.cta_label || planButtonLabel}</strong>
                                </div>
                                {pricingPreview.map((plan) => (
                                    <div key={plan.key} className="ve-profile-plan-detail__row">
                                        <span>{plan.label}</span>
                                        <strong>{plan.value}</strong>
                                    </div>
                                ))}
                            </div>
                            <button type="button" className="ve-profile-side-card__button" onClick={handleManagePlan}>
                                {bootstrap.upgrade?.cta_label || planButtonLabel}
                            </button>
                        </section>

                        {(supportEmail || faqUrl || supportWhatsappUrl) ? (
                            <section className="ve-profile-side-card">
                                <h3 className="ve-profile-side-card__title">Quick Help</h3>
                                <div className="ve-profile-side-grid">
                                    <button type="button" className="ve-profile-side-grid__item" onClick={handleContactSupport}>
                                        <MessageSquare className="h-5 w-5 text-[#7c3aed]" />
                                        <span>Contact Support</span>
                                    </button>
                                    {faqUrl ? (
                                        <button type="button" className="ve-profile-side-grid__item" onClick={() => openExternalUrl(faqUrl, 'FAQ is not configured yet.')}>
                                            <HelpCircle className="h-5 w-5 text-[#7c3aed]" />
                                            <span>Help Center</span>
                                        </button>
                                    ) : null}
                                </div>
                            </section>
                        ) : null}

                        <section className="ve-profile-side-card">
                            <h3 className="ve-profile-side-card__title">Delete Account</h3>
                            <p className="ve-profile-side-card__copy">
                                {accountDeletionRequest
                                    ? `Deletion scheduled for ${deletionScheduledLabel}. You can still withdraw this request.`
                                    : 'Start a 7-day delete request if you want to permanently remove this account.'}
                            </p>
                            <button
                                type="button"
                                className="ve-profile-logout-button"
                                onClick={() => setDeleteConfirmVisible(true)}
                                style={accountDeletionRequest
                                    ? { background: '#fff7ed', color: '#9a3412', borderColor: '#fdba74' }
                                    : { background: '#fff1f2', color: '#be123c', borderColor: '#fda4af' }}
                            >
                                <Trash2 className="h-[18px] w-[18px]" />
                                <span>{accountDeletionRequest ? 'Withdraw Request' : 'Delete Account'}</span>
                            </button>
                        </section>

                        <section className="ve-profile-side-card ve-profile-side-card--logout">
                            <h3 className="ve-profile-side-card__title">Logout</h3>
                            <p className="ve-profile-side-card__copy">Logout from your account on this device.</p>
                            <button type="button" className="ve-profile-logout-button" onClick={() => setLogoutConfirmVisible(true)}>
                                <LogOut className="h-[18px] w-[18px]" />
                                <span>Logout</span>
                            </button>
                        </section>
                    </aside>
                </div>

                <button type="button" className="ve-profile-logout-button ve-profile-logout-button--mobile" onClick={() => setLogoutConfirmVisible(true)}>
                    <LogOut className="h-[18px] w-[18px]" />
                    <span>Logout</span>
                </button>
            </div>

            {logoutConfirmVisible ? (
                <div className="ve-profile-modal" role="dialog" aria-modal="true" aria-label="Logout confirmation">
                    <div className="ve-profile-modal__backdrop" onClick={() => setLogoutConfirmVisible(false)} aria-hidden="true" />
                    <div className="ve-profile-modal__panel">
                        <h3 className="ve-profile-modal__title">Logout?</h3>
                        <p className="ve-profile-modal__copy">Are you sure you want to logout?</p>
                        <div className="ve-profile-modal__actions">
                            <button type="button" className="ve-profile-modal__button is-cancel" onClick={() => setLogoutConfirmVisible(false)}>
                                Cancel
                            </button>
                            <button type="button" className="ve-profile-modal__button is-danger" onClick={handleLogoutConfirm} disabled={busy}>
                                {busy ? 'Logging out...' : 'Logout'}
                            </button>
                        </div>
                    </div>
                </div>
            ) : null}

            {deleteConfirmVisible ? (
                <div className="ve-profile-modal" role="dialog" aria-modal="true" aria-label="Account deletion confirmation">
                    <div className="ve-profile-modal__backdrop" onClick={deleteBusy ? undefined : closeDeleteRequestModal} aria-hidden="true" />
                    <div className="ve-profile-modal__panel">
                        {accountDeletionRequest ? (
                            <>
                                <h3 className="ve-profile-modal__title">Deletion scheduled</h3>
                                <p className="ve-profile-modal__copy">
                                    Your account will be deleted on {deletionScheduledLabel}. Till then, the app will keep working normally and you can still take back this decision.
                                </p>
                                <div className="mt-4 rounded-[16px] border border-amber-200 bg-amber-50 px-4 py-3 text-left text-sm text-amber-900">
                                    <p className="font-semibold">Deletion window active</p>
                                    <p className="mt-1">Tap below if you want to withdraw this delete request before the 7-day window ends.</p>
                                </div>
                                <div className="ve-profile-modal__actions">
                                    <button type="button" className="ve-profile-modal__button is-cancel" onClick={closeDeleteRequestModal} disabled={deleteBusy}>
                                        Close
                                    </button>
                                    <button type="button" className="ve-profile-modal__button is-danger" onClick={withdrawDeleteRequest} disabled={deleteBusy}>
                                        {deleteBusy ? 'Withdrawing...' : 'Withdraw Delete Request'}
                                    </button>
                                </div>
                            </>
                        ) : (
                            <>
                                <h3 className="ve-profile-modal__title">Delete account?</h3>
                                <p className="ve-profile-modal__copy">
                                    Your account will stay fully active for the next 7 days. Enter your current password and type DELETE to schedule permanent deletion.
                                </p>
                                <div className="mt-4 space-y-3 text-left">
                                    <ProfileInput
                                        label="Current Password"
                                        type="password"
                                        value={deleteForm.current_password}
                                        onChange={(event) => setDeleteForm((current) => ({ ...current, current_password: event.target.value }))}
                                        error={deleteErrors.current_password}
                                    />
                                    <ProfileInput
                                        label="Type DELETE to Confirm"
                                        type="text"
                                        value={deleteForm.confirmation}
                                        onChange={(event) => setDeleteForm((current) => ({ ...current, confirmation: event.target.value }))}
                                        error={deleteErrors.confirmation}
                                    />
                                </div>
                                <div className="ve-profile-modal__actions">
                                    <button type="button" className="ve-profile-modal__button is-cancel" onClick={closeDeleteRequestModal} disabled={deleteBusy}>
                                        Cancel
                                    </button>
                                    <button type="button" className="ve-profile-modal__button is-danger" onClick={submitDeleteRequest} disabled={busy || deleteBusy}>
                                        {deleteBusy ? 'Scheduling...' : 'Schedule Deletion'}
                                    </button>
                                </div>
                            </>
                        )}
                    </div>
                </div>
            ) : null}

            {examChangeConfirmVisible && examChangeTarget ? (
                <div className="ve-profile-modal" role="dialog" aria-modal="true" aria-label="Change target exam confirmation">
                    <div className="ve-profile-modal__backdrop" onClick={cancelExamChange} aria-hidden="true" />
                    <div className="ve-profile-modal__panel">
                        <h3 className="ve-profile-modal__title">Change exam?</h3>
                        <p className="ve-profile-modal__copy">
                            Are you sure you want to change your target exam to {examChangeTarget.label}?
                        </p>
                        <div className="ve-profile-modal__actions">
                            <button type="button" className="ve-profile-modal__button is-cancel" onClick={cancelExamChange}>
                                Cancel
                            </button>
                            <button type="button" className="ve-profile-modal__button is-primary" onClick={confirmExamChange}>
                                Accept
                            </button>
                        </div>
                    </div>
                </div>
            ) : null}

            {notice && (
                <div className="pointer-events-none fixed bottom-24 left-1/2 z-50 w-[calc(100%-2rem)] max-w-sm -translate-x-1/2">
                    <div
                        className="rounded-2xl border px-4 py-3 text-center text-sm font-semibold backdrop-blur-xl"
                        style={{ borderColor: 'var(--border-strong)', background: 'color-mix(in srgb, var(--panel-strong) 92%, transparent)', color: 'var(--text-strong)', boxShadow: 'var(--shadow)' }}
                    >
                        {notice}
                    </div>
                </div>
            )}
        </div>
    );
}

function ProfileSurface({ title, children }) {
    return (
        <section className="rounded-[20px] border p-4" style={{ background: 'var(--panel)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
            {title && <p className="mb-3 text-[16px] font-semibold" style={{ color: 'var(--text-strong)' }}>{title}</p>}
            <div className="space-y-0">{children}</div>
        </section>
    );
}

function ProfileAccordion({ title, icon: Icon, open, onToggle, children }) {
    return (
        <section className="overflow-hidden rounded-[20px] border" style={{ background: 'var(--panel)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
            <button
                type="button"
                onClick={onToggle}
                className="flex w-full items-center justify-between px-4 py-4 text-left transition duration-150 active:scale-[0.99]"
            >
                <div className="flex items-center gap-3">
                    <Icon className="h-4 w-4" style={{ color: 'var(--text-strong)' }} />
                    <span className="text-[16px] font-semibold" style={{ color: 'var(--text-strong)' }}>{title}</span>
                </div>
                <ChevronDown
                    className={clsx('h-4 w-4 transition duration-200', open && 'rotate-180')}
                    style={{ color: 'var(--text-soft)' }}
                />
            </button>
            <div
                className="grid overflow-hidden transition-[grid-template-rows,opacity,transform] duration-300 ease-out"
                style={{
                    gridTemplateRows: open ? '1fr' : '0fr',
                    opacity: open ? 1 : 0,
                    transform: `translateY(${open ? '0px' : '-6px'})`,
                }}
            >
                <div className="min-h-0">
                    <div className="border-t px-4 pb-4 pt-3" style={{ borderColor: 'var(--border)' }}>
                        {children}
                    </div>
                </div>
            </div>
        </section>
    );
}

function ProfileRowButton({ icon: Icon, label, onClick, border = false }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={clsx('flex w-full items-center justify-between py-3 text-left transition duration-150 active:scale-[0.98]', border && 'border-t')}
            style={border ? { borderColor: 'var(--border)' } : undefined}
        >
            <div className="flex items-center gap-3">
                <Icon className="h-4 w-4" style={{ color: 'var(--text-soft)' }} />
                <span className="text-[14px]" style={{ color: 'var(--text-strong)' }}>{label}</span>
            </div>
            <ChevronRight className="h-4 w-4" style={{ color: 'var(--text-soft)' }} />
        </button>
    );
}

function ProfileAvatar({ avatarUrl, name, editable = false, onTrigger, uploadProgress = null }) {
    const hasAvatar = Boolean(avatarUrl);
    const showUploadProgress = uploadProgress !== null;

    return (
        <button type="button" onClick={onTrigger} className="relative shrink-0 transition duration-150 active:scale-[0.98]">
            {hasAvatar ? (
                <img src={avatarUrl} alt={name} className="h-16 w-16 rounded-full object-cover" />
            ) : (
                <div className="flex h-16 w-16 items-center justify-center rounded-full text-lg font-semibold" style={{ background: 'var(--accent-soft)', color: 'var(--text-strong)' }}>
                    {getInitials(name)}
                </div>
            )}
            {showUploadProgress ? (
                <span className="ve-profile-avatar-progress">
                    <span className="ve-profile-avatar-progress__ring" style={{ background: `conic-gradient(#f97316 0deg ${(uploadProgress / 100) * 360}deg, rgba(15, 23, 42, 0.16) ${(uploadProgress / 100) * 360}deg 360deg)` }} />
                    <span className="ve-profile-avatar-progress__core">{uploadProgress}%</span>
                </span>
            ) : null}
            {editable && (
                <span className="absolute bottom-0 right-0 flex h-6 w-6 items-center justify-center rounded-full border" style={{ background: 'var(--panel)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)' }}>
                    {hasAvatar ? <Pencil className="h-3.5 w-3.5" /> : <Plus className="h-3.5 w-3.5" />}
                </span>
            )}
        </button>
    );
}

function HeaderAvatarBadge({ avatarUrl, name, className = 've-header-avatar-badge' }) {
    if (avatarUrl) {
        return <img src={avatarUrl} alt={name} className={`ve-header-avatar-image ${className}`.trim()} />;
    }

    return <span className={className}>{getInitials(name)}</span>;
}

function ProfileSubScreen({ title, onBack, children, footer, className = '' }) {
    return (
        <div className={clsx('student-subpage', className)}>
            <StudentDetailHeader
                tone="profile"
                title={title}
                subtitle={title === 'Change Password' ? 'Keep your account secure.' : 'Update your account details.'}
                onBack={onBack}
                rightContent={(
                    <span className="student-detail-header__icon" aria-hidden="true">
                        {title === 'Change Password' ? <Lock className="h-5 w-5" /> : <UserRound className="h-5 w-5" />}
                    </span>
                )}
            />

            <div className="student-subpage__content">
                <section className="student-card student-card--form">
                    {children}
                </section>

                {footer ? <div className="student-subpage__footer">{footer}</div> : null}
            </div>
        </div>
    );
}

function ProfileInput({ label, error, ...props }) {
    return (
        <label className="block space-y-2">
            <span className="text-[13px] font-medium" style={{ color: 'var(--text-soft)' }}>{label}</span>
            <input
                {...props}
                className="w-full rounded-[12px] border px-3 py-3 text-sm outline-none"
                style={{ background: 'var(--surface-soft)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)' }}
            />
            {error && <p className="text-xs text-rose-400">{error}</p>}
        </label>
    );
}

function ProfileSelect({ label, value, onChange, options, placeholder = 'Select option', disabled = false }) {
    return (
        <label className="block space-y-2">
            <span className="text-[13px] font-medium" style={{ color: 'var(--text-soft)' }}>{label}</span>
            <select
                value={value}
                onChange={(event) => onChange(event.target.value)}
                disabled={disabled}
                className="w-full rounded-[12px] border px-3 py-3 text-sm outline-none"
                style={{
                    background: 'var(--surface-soft)',
                    borderColor: 'var(--border-strong)',
                    color: value ? 'var(--text-strong)' : 'var(--text-soft)',
                    opacity: disabled ? 0.72 : 1,
                }}
            >
                <option value="">{placeholder}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>{option.label}</option>
                ))}
            </select>
        </label>
    );
}

function getProfileExamOptions(bootstrap) {
    const exams = bootstrap.catalog.exams || [];
    if (exams.length > 0) {
        return exams.map((exam) => ({
            value: String(exam.id),
            label: exam.name,
        }));
    }

    return [{
        value: String(bootstrap.catalog.exam_id || ''),
        label: bootstrap.user.selected_exam || 'Target Exam',
    }];
}

function toNonNegativeNumber(value, fallback = null) {
    const n = Number(value);
    if (!Number.isFinite(n)) return fallback;
    return Math.max(0, n);
}

function formatProfilePlanLabel(planType) {
    const normalized = String(planType || '').toLowerCase();

    if (normalized === 'premium') return 'Premium';
    if (normalized === 'free') return 'Free';
    if (normalized === 'trial') return 'Trial';

    return normalized ? normalized.charAt(0).toUpperCase() + normalized.slice(1) : '--';
}

function formatProfileDateLabel(value) {
    if (!value) {
        return '--';
    }

    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return '--';
    }

    return parsed.toLocaleDateString([], { day: '2-digit', month: 'short', year: 'numeric' });
}

function buildProfilePricingPreview(pricingPlans = []) {
    if (!Array.isArray(pricingPlans) || pricingPlans.length === 0) {
        return [];
    }

    return pricingPlans
        .filter((plan) => toNonNegativeNumber(plan?.current_price ?? plan?.standard_price ?? plan?.mrp_price, null) !== null)
        .sort((left, right) => {
            const featuredDelta = Number(Boolean(right?.is_featured)) - Number(Boolean(left?.is_featured));
            if (featuredDelta !== 0) {
                return featuredDelta;
            }

            const leftAmount = toNonNegativeNumber(left?.current_price ?? left?.standard_price ?? left?.mrp_price, Number.MAX_SAFE_INTEGER);
            const rightAmount = toNonNegativeNumber(right?.current_price ?? right?.standard_price ?? right?.mrp_price, Number.MAX_SAFE_INTEGER);

            return leftAmount - rightAmount;
        })
        .slice(0, 2)
        .map((plan) => ({
            key: `${plan?.slug || plan?.id || 'plan'}`,
            label: `${plan?.display_title || plan?.name || 'Premium Plan'}`.trim(),
            value: formatProfilePricingValue(plan),
        }));
}

function formatProfilePricingValue(plan = {}) {
    const amount = toNonNegativeNumber(plan?.current_price ?? plan?.standard_price ?? plan?.mrp_price, null);
    const periodLabel = `${plan?.period_label || plan?.billing_cycle_label || plan?.duration_label || ''}`.trim();

    if (amount === null) {
        return periodLabel || '--';
    }

    const normalizedPeriod = periodLabel.toLowerCase();

    return normalizedPeriod
        ? `Rs ${Number(amount).toLocaleString('en-IN')} / ${normalizedPeriod}`
        : `Rs ${Number(amount).toLocaleString('en-IN')}`;
}

function getProfileDailyLimitLabel(planRule = {}) {
    const totalLimit = toNonNegativeNumber(planRule?.daily_practice_limit_total, 0);
    const subjectLimit = toNonNegativeNumber(planRule?.daily_subject_practice_limit, 0);
    const randomLimit = toNonNegativeNumber(planRule?.daily_random_practice_limit, 0);
    const mockLimit = toNonNegativeNumber(planRule?.daily_mock_limit, 0);
    const weeklyMockLimit = toNonNegativeNumber(planRule?.weekly_mock_limit, 0);

    if (totalLimit > 0) return `${totalLimit} Q/Day`;
    if (subjectLimit > 0 && randomLimit > 0) return `${subjectLimit + randomLimit} Q/Day`;
    if (subjectLimit > 0) return `${subjectLimit} Q/Day`;
    if (randomLimit > 0) return `${randomLimit} Q/Day`;
    if (mockLimit > 0) return `${mockLimit} Mock/Day`;
    if (weeklyMockLimit > 0) return `${weeklyMockLimit} Mock/Week`;

    return '--';
}

function formatCoins(user = {}, wallet = {}) {
    const coinsLeft = toNonNegativeNumber(user?.coins_left ?? user?.coins ?? wallet?.coins_balance ?? null, null);
    if (coinsLeft !== null) return `${coinsLeft} coins left`;

    const used = toNonNegativeNumber(user?.daily_coins_used, null);
    const limit = toNonNegativeNumber(user?.daily_coin_limit, null);
    if (used !== null && limit !== null) return `${Math.min(used, limit)}/${limit} coins used today`;

    return '-- coins';
}

async function copyTextToClipboard(text) {
    if (!text || typeof document === 'undefined') {
        return false;
    }

    if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
        try {
            await navigator.clipboard.writeText(text);

            return true;
        } catch {
        }
    }

    try {
        const textArea = document.createElement('textarea');
        textArea.value = text;
        textArea.setAttribute('readonly', '');
        textArea.style.position = 'absolute';
        textArea.style.left = '-9999px';
        document.body.appendChild(textArea);
        textArea.select();
        const copied = document.execCommand('copy');
        document.body.removeChild(textArea);

        return copied;
    } catch {
        return false;
    }
}

function buildProfileWebsiteUrl(path) {
    if (typeof window === 'undefined' || !window.location?.origin) {
        return null;
    }

    try {
        return new URL(path, window.location.origin).toString();
    } catch {
        return null;
    }
}

function resolveStudentPublicUrl(path) {
    const rawPath = `${path || ''}`.trim();
    if (!rawPath) {
        return null;
    }

    if (/^(https?:)?\/\//i.test(rawPath) || /^(data:|blob:)/i.test(rawPath)) {
        return rawPath;
    }

    const studentApiBase = document
        .querySelector('meta[name="student-api-base"]')
        ?.getAttribute('content')
        ?.replace(/\/$/, '') || '';

    const publicRoot = studentApiBase.replace(/\/student-api$/i, '');

    if (!publicRoot) {
        return rawPath;
    }

    return `${publicRoot}${rawPath.startsWith('/') ? rawPath : `/${rawPath}`}`;
}

function resolveQuestionDiagramUrl(diagram) {
    const raw = `${diagram?.url || ''}`.trim();
    if (!raw) {
        return null;
    }

    if (typeof window === 'undefined' || !window.location?.origin) {
        return raw;
    }

    try {
        return new URL(raw, window.location.origin).toString();
    } catch {
        return raw;
    }
}

function getQuestionDiagramDisplayMeta(diagram) {
    const width = Number(diagram?.width || 0);
    const height = Number(diagram?.height || 0);

    if (width > 0 && height > width * 1.05) {
        return {
            displayHeightClass: 'max-h-[22rem]',
            framePaddingClass: 'p-3',
        };
    }

    if (width > height * 1.1) {
        return {
            displayHeightClass: 'max-h-[17rem]',
            framePaddingClass: 'p-2.5',
        };
    }

    return {
        displayHeightClass: 'max-h-[19.5rem]',
        framePaddingClass: 'p-3',
    };
}

function QuestionDiagram({ diagram, className = 'mt-4' }) {
    const url = resolveQuestionDiagramUrl(diagram);
    if (!url) {
        return null;
    }
    const { displayHeightClass, framePaddingClass } = getQuestionDiagramDisplayMeta(diagram);

    const meta = [];
    if (diagram?.width && diagram?.height) {
        meta.push(`${diagram.width} x ${diagram.height}px`);
    }
    if (diagram?.size_bytes) {
        meta.push(`${(Number(diagram.size_bytes) / 1024).toFixed(1)} KB`);
    }

    return (
        <div className={className}>
            <div className="overflow-hidden rounded-[24px] border p-3" style={{ borderColor: 'var(--border)', background: 'var(--surface)' }}>
                <div className="mb-3 flex flex-wrap items-center justify-between gap-3 text-[11px] uppercase tracking-[0.24em]" style={{ color: 'var(--text-soft)' }}>
                    <span>Diagram</span>
                    {meta.length > 0 ? <span className="text-right">{meta.join(' | ')}</span> : null}
                </div>
                <div className={`overflow-hidden rounded-[20px] border bg-white ${framePaddingClass}`} style={{ borderColor: 'rgba(148, 163, 184, 0.18)' }}>
                    <img src={url} alt="Question diagram" className={`${displayHeightClass} w-full object-contain`} />
                </div>
                {false ? (
                    <p className="mt-3 text-xs" style={{ color: 'var(--text-soft)' }}>{meta.join(' · ')}</p>
                ) : null}
            </div>
        </div>
    );
}

function buildReferralInvitePayload(user = {}, branding = null) {
    const referralCode = `${user?.referral_code || ''}`.trim();
    const brandName = `${branding?.website_name || branding?.app_name || 'Vertex Exam'}`.trim() || 'Vertex Exam';
    const inviteUrl = referralCode ? buildProfileWebsiteUrl(`/refer/${encodeURIComponent(referralCode)}`) : null;
    const posterUrl = buildProfileWebsiteUrl('/images/referrals/refer-and-earn-poster.webp');
    const inviteMessage = referralCode
        ? `Join ${brandName} with my referral code ${referralCode}. Open my invite here: ${inviteUrl || buildProfileWebsiteUrl('/') || ''}`
        : '';

    return {
        referralCode,
        brandName,
        inviteUrl,
        posterUrl,
        inviteMessage,
        shareTitle: `${brandName} Referral`,
    };
}

async function shareReferralInvite(invite) {
    if (!invite?.referralCode) {
        return 'missing';
    }

    if (typeof navigator !== 'undefined' && typeof navigator.share === 'function') {
        try {
            if (invite.posterUrl && typeof File !== 'undefined' && typeof navigator.canShare === 'function') {
                const response = await fetch(invite.posterUrl, { cache: 'no-store' });

                if (response.ok) {
                    const blob = await response.blob();
                    const file = new File([blob], 'vertex-referral-poster.webp', { type: blob.type || 'image/webp' });

                    if (navigator.canShare({ files: [file] })) {
                        await navigator.share({
                            title: invite.shareTitle,
                            text: invite.inviteMessage,
                            files: [file],
                        });

                        return 'shared';
                    }
                }
            }

            await navigator.share({
                title: invite.shareTitle,
                text: invite.inviteMessage,
                url: invite.inviteUrl || undefined,
            });

            return 'shared';
        } catch (error) {
            if (error?.name === 'AbortError') {
                return 'cancelled';
            }
        }
    }

    return (await copyTextToClipboard(invite.inviteMessage)) ? 'copied_message' : 'unsupported';
}

function validateProfilePasswordForm(passwordForm) {
    const errors = {};
    const password = passwordForm.new_password || '';

    if (!passwordForm.old_password.trim()) {
        errors.old_password = 'Enter your old password.';
    }

    if (password.length < 8 || !/\d/.test(password) || !/[!@#$%^&*(),.?":{}|<>_\-\\/\[\];'`~+=]/.test(password)) {
        errors.new_password = 'Use at least 8 characters with 1 number and 1 special character.';
    }

    if (passwordForm.confirm_password !== password) {
        errors.confirm_password = 'Passwords do not match.';
    }

    return errors;
}

export default ProfilePage;


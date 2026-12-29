export type DailyCheckInStatus = {
    date: string;
    timezone: string;
    serverNow: string;
    nextClaimAt: string;
    claimedToday: boolean;
    day: number;
    reward: number;
    claimedDays: number;
    rewards: number[];
};

export type CheckInResult = {
    credited: boolean;
    reward: number;
    balance: number;
    dailyCheckIn: DailyCheckInStatus;
};

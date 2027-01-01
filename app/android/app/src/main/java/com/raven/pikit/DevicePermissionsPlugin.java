package com.raven.pikit;

import android.app.Activity;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.provider.Settings;

import androidx.core.app.ActivityCompat;
import androidx.core.app.NotificationCompat;
import androidx.core.app.NotificationManagerCompat;
import androidx.core.content.ContextCompat;

import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;
import com.getcapacitor.annotation.PermissionCallback;

import java.lang.reflect.Method;
import java.util.ArrayList;
import java.util.List;

@CapacitorPlugin(
    name = "DevicePermissions",
    permissions = {
        @Permission(
            alias = "notifications",
            strings = { "android.permission.POST_NOTIFICATIONS" }
        ),
        @Permission(
            alias = "camera",
            strings = { "android.permission.CAMERA" }
        ),
        @Permission(
            alias = "location",
            strings = {
                "android.permission.ACCESS_FINE_LOCATION",
                "android.permission.ACCESS_COARSE_LOCATION"
            }
        ),
        @Permission(
            alias = "photos",
            strings = { "android.permission.READ_MEDIA_IMAGES" }
        ),
        @Permission(
            alias = "photos_legacy",
            strings = { "android.permission.READ_EXTERNAL_STORAGE" }
        )
    }
)
public class DevicePermissionsPlugin extends Plugin {
    private static final String PREFS_NAME = "pikit_device_permissions";
    private static final String ALERT_CHANNEL_ID = "pikit_alerts";
    private static final String ALERT_CHANNEL_NAME = "Pikit Delivery & Account Alerts";
    private static final String PERM_NOTIFICATIONS = "android.permission.POST_NOTIFICATIONS";
    private static final String PERM_CAMERA = "android.permission.CAMERA";
    private static final String PERM_FINE_LOCATION = "android.permission.ACCESS_FINE_LOCATION";
    private static final String PERM_COARSE_LOCATION = "android.permission.ACCESS_COARSE_LOCATION";
    private static final String PERM_READ_MEDIA_IMAGES = "android.permission.READ_MEDIA_IMAGES";
    private static final String PERM_READ_EXTERNAL_STORAGE = "android.permission.READ_EXTERNAL_STORAGE";

    @PluginMethod
    public void checkAll(PluginCall call) {
        call.resolve(buildStatusObject());
    }

    @PluginMethod
    public void requestPermission(PluginCall call) {
        String key = call.getString("permission", "");
        String alias = mapKeyToAlias(key);

        if (alias == null) {
            call.reject("Unsupported permission key: " + key);
            return;
        }

        if ("notifications".equals(key) && Build.VERSION.SDK_INT < 33) {
            if (!NotificationManagerCompat.from(getContext()).areNotificationsEnabled()) {
                markRequested(key);
            }
            call.resolve(buildStatusObject());
            return;
        }

        markRequested(key);
        requestPermissionForAlias(alias, call, "permissionResultCallback");
    }

    @PluginMethod
    public void requestCorePermissions(PluginCall call) {
        List<String> aliases = new ArrayList<>();

        if (Build.VERSION.SDK_INT >= 33 && !"granted".equals(getNotificationsStatus())) {
            markRequested("notifications");
            aliases.add("notifications");
        }
        if (!"granted".equals(getSinglePermissionStatus("camera", PERM_CAMERA))) {
            markRequested("camera");
            aliases.add("camera");
        }
        if (!"granted".equals(getLocationStatus())) {
            markRequested("location");
            aliases.add("location");
        }
        if (!"granted".equals(getPhotosStatus())) {
            markRequested("photos");
            aliases.add(Build.VERSION.SDK_INT >= 33 ? "photos" : "photos_legacy");
        }

        if (aliases.isEmpty()) {
            call.resolve(buildStatusObject());
            return;
        }

        requestPermissionForAliases(aliases.toArray(new String[0]), call, "permissionResultCallback");
    }

    @PermissionCallback
    private void permissionResultCallback(PluginCall call) {
        call.resolve(buildStatusObject());
    }

    @PluginMethod
    public void openAppSettings(PluginCall call) {
        Context context = getContext();
        Intent intent = new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS);
        intent.setData(Uri.fromParts("package", context.getPackageName(), null));
        intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        context.startActivity(intent);

        JSObject result = new JSObject();
        result.put("opened", true);
        call.resolve(result);
    }

    @PluginMethod
    public void exitApp(PluginCall call) {
        Activity activity = getActivity();
        if (activity != null) {
            activity.runOnUiThread(activity::finish);
        }
        call.resolve();
    }

    @PluginMethod
    public void showLocalNotification(PluginCall call) {
        Context context = getContext();
        JSObject result = new JSObject();

        if (!NotificationManagerCompat.from(context).areNotificationsEnabled()) {
            result.put("shown", false);
            call.resolve(result);
            return;
        }

        if (Build.VERSION.SDK_INT >= 33
            && ContextCompat.checkSelfPermission(context, PERM_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            result.put("shown", false);
            call.resolve(result);
            return;
        }

        ensureNotificationChannel(context);

        String title = call.getString("title", "Pikit update");
        String body = call.getString("body", "You have a new update in Pikit.");
        String rawId = call.getString("id", String.valueOf(System.currentTimeMillis()));
        int notificationId = rawId != null ? rawId.hashCode() : (int) System.currentTimeMillis();

        Intent launchIntent = new Intent(context, MainActivity.class);
        launchIntent.setFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        int pendingFlags = PendingIntent.FLAG_UPDATE_CURRENT;
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            pendingFlags |= PendingIntent.FLAG_IMMUTABLE;
        }
        PendingIntent contentIntent = PendingIntent.getActivity(context, notificationId, launchIntent, pendingFlags);

        int iconRes = context.getApplicationInfo().icon;
        NotificationCompat.Builder builder = new NotificationCompat.Builder(context, ALERT_CHANNEL_ID)
            .setSmallIcon(iconRes != 0 ? iconRes : android.R.drawable.ic_dialog_info)
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(new NotificationCompat.BigTextStyle().bigText(body))
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setAutoCancel(true)
            .setContentIntent(contentIntent);

        try {
            NotificationManagerCompat.from(context).notify(notificationId, builder.build());
            result.put("shown", true);
        } catch (SecurityException exception) {
            result.put("shown", false);
        }

        call.resolve(result);
    }

    private void ensureNotificationChannel(Context context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) {
            return;
        }

        NotificationManager manager = context.getSystemService(NotificationManager.class);
        if (manager == null || manager.getNotificationChannel(ALERT_CHANNEL_ID) != null) {
            return;
        }

        NotificationChannel channel = new NotificationChannel(
            ALERT_CHANNEL_ID,
            ALERT_CHANNEL_NAME,
            NotificationManager.IMPORTANCE_HIGH
        );
        channel.setDescription("Delivery updates, account alerts, and app release announcements from Pikit.");
        manager.createNotificationChannel(channel);
    }

    private String mapKeyToAlias(String key) {
        if ("notifications".equals(key)) return "notifications";
        if ("camera".equals(key)) return "camera";
        if ("location".equals(key)) return "location";
        if ("photos".equals(key)) return Build.VERSION.SDK_INT >= 33 ? "photos" : "photos_legacy";
        return null;
    }

    private JSObject buildStatusObject() {
        JSObject result = new JSObject();
        result.put("notifications", getNotificationsStatus());
        result.put("camera", getSinglePermissionStatus("camera", PERM_CAMERA));
        result.put("location", getLocationStatus());
        result.put("locationAccuracy", getLocationAccuracy());
        result.put("photos", getPhotosStatus());
        result.put("firebaseConfigured", isFirebaseConfigured());
        result.put("sdkInt", Build.VERSION.SDK_INT);
        return result;
    }

    private String getNotificationsStatus() {
        Context context = getContext();
        boolean systemEnabled = NotificationManagerCompat.from(context).areNotificationsEnabled();

        if (Build.VERSION.SDK_INT < 33) {
            if (systemEnabled) {
                return "granted";
            }
            return wasRequested("notifications") ? "denied" : "prompt";
        }

        boolean granted = ContextCompat.checkSelfPermission(context, PERM_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED;
        if (granted) {
            return systemEnabled ? "granted" : "denied";
        }

        return resolveUnapprovedStatus("notifications", PERM_NOTIFICATIONS);
    }

    private String getLocationStatus() {
        Context context = getContext();
        boolean fineGranted = ContextCompat.checkSelfPermission(context, PERM_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED;
        boolean coarseGranted = ContextCompat.checkSelfPermission(context, PERM_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED;

        if (fineGranted || coarseGranted) {
            return "granted";
        }

        return resolveUnapprovedStatus("location", PERM_FINE_LOCATION);
    }

    private String getLocationAccuracy() {
        Context context = getContext();
        if (ContextCompat.checkSelfPermission(context, PERM_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED) {
            return "precise";
        }
        if (ContextCompat.checkSelfPermission(context, PERM_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED) {
            return "approximate";
        }
        return "none";
    }

    private String getPhotosStatus() {
        String perm = Build.VERSION.SDK_INT >= 33 ? PERM_READ_MEDIA_IMAGES : PERM_READ_EXTERNAL_STORAGE;
        return getSinglePermissionStatus("photos", perm);
    }

    private String getSinglePermissionStatus(String key, String permission) {
        if (ContextCompat.checkSelfPermission(getContext(), permission) == PackageManager.PERMISSION_GRANTED) {
            return "granted";
        }
        return resolveUnapprovedStatus(key, permission);
    }

    private String resolveUnapprovedStatus(String key, String permission) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.M) {
            return "denied";
        }
        Activity activity = getActivity();
        if (wasRequested(key) && activity != null && !ActivityCompat.shouldShowRequestPermissionRationale(activity, permission)) {
            return "denied";
        }
        return "prompt";
    }

    private boolean isFirebaseConfigured() {
        try {
            Class<?> firebaseAppClass = Class.forName("com.google.firebase.FirebaseApp");
            Method getAppsMethod = firebaseAppClass.getMethod("getApps", Context.class);
            Object appsObj = getAppsMethod.invoke(null, getContext());
            if (appsObj instanceof List<?>) {
                return !((List<?>) appsObj).isEmpty();
            }
        } catch (Throwable ignored) {
            return false;
        }
        return false;
    }

    private SharedPreferences prefs() {
        return getContext().getSharedPreferences(PREFS_NAME, Context.MODE_PRIVATE);
    }

    private boolean wasRequested(String key) {
        return prefs().getBoolean("requested_" + key, false);
    }

    private void markRequested(String key) {
        prefs().edit().putBoolean("requested_" + key, true).apply();
    }
}

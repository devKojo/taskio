export const showBlockingSpinner = (spinner) => {
    spinner.value?.show({ message: 'Please wait…', blocking: true });
    setTimeout(() => spinner.value?.hide(), 2000);
}
